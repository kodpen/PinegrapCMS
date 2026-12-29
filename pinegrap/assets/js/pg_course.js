/**
 * Pinegrap - Enterprise Website Platform
 *
 * The learner's course blocks (data-pg-course) on a published page:
 * "Mark as done" (done), "Course progress" (progress), "Course lessons"
 * (lessons) and "My courses" (mine). Each block is hidden in its markup;
 * this file asks course_action.php for the view of the page's course and
 * shows and fills the blocks it has something for. A visitor or a member
 * without the course's folder sees the lessons' names only; "Mark as done",
 * the progress and "My courses" stay hidden for them.
 *
 * The page gives window.pgCourseConfig = {door, page, labels}
 * (pg_course_blocks_inject()). Without it (the editor's Preview) the blocks
 * stay as they are.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */
(function (root) {
    'use strict';

    // The badge each lesson state wears; Bootstrap 5.3 theme classes, so
    // both colour modes read.
    var STATE_CLASS = {
        done: 'text-bg-success',
        open: 'text-bg-primary',
        opens: 'text-bg-secondary',
        locked: 'bg-body-secondary text-body-secondary',
        away: 'bg-body-secondary text-body-secondary'
    };

    // A text in the page's language by its English key; %1 and %2 take
    // the values given.
    function text(labels, key, one, two) {
        var out = (labels && typeof labels[key] === 'string') ? labels[key] : key;
        if (one !== undefined) out = out.split('%1').join(String(one));
        if (two !== undefined) out = out.split('%2').join(String(two));
        return out;
    }

    // A Y-m-d day as the page's language writes it, read at noon so no time
    // zone moves it to another day. A language that writes the month first
    // (English) puts the day before it on a site whose dates do.
    function day(ymd, lang, dayFirst) {
        var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
        if (!m) return String(ymd || '');
        var date = new Date(+m[1], +m[2] - 1, +m[3], 12);
        try {
            var format = new Intl.DateTimeFormat(lang || undefined, { year: 'numeric', month: 'long', day: 'numeric' });
            var part = {};
            var order = format.formatToParts(date).filter(function (piece) {
                part[piece.type] = piece.value;
                return piece.type !== 'literal';
            }).map(function (piece) { return piece.type; }).join(' ');
            return (dayFirst && order === 'month day year') ? part.day + ' ' + part.month + ' ' + part.year : format.format(date);
        } catch (e) {
            return date.toDateString();
        }
    }

    // The words of a lesson's state badge.
    function stateText(labels, lesson, lang, dayFirst) {
        if (lesson.state === 'done') return text(labels, 'Done');
        if (lesson.state === 'opens') return text(labels, 'Opens on', day(lesson.opens_on, lang, dayFirst));
        if (lesson.state === 'locked') return text(labels, 'Locked');
        if (lesson.state === 'away') return text(labels, 'Away');
        return text(labels, 'Open');
    }

    // The progress line: "4 of 12 lessons done", or "Course complete".
    function countText(labels, view) {
        return view.complete ? text(labels, 'Complete') : text(labels, 'Progress', view.done, view.total);
    }

    function percent(view) {
        return view.total > 0 ? Math.round(view.done * 100 / view.total) : 0;
    }

    // The words a refused press shows. A member whose session ended is
    // asked to sign in again, one whose access ended is told so, and so is one
    // whose lesson was taken out of the course or off the site while they had
    // it open: trying again cannot help any of them.
    function refusal(labels, answer, status) {
        var error = answer && answer.error;
        if (error === 'person') return String(answer.message || '');
        // The site firewall or a busy database: its own sentence says why.
        if (answer && answer.code && answer.message) return String(answer.message);
        if (error === 'quiz') return text(labels, 'Quiz', answer.need);
        if (error === 'lesson') return text(labels, 'Gone');
        if (error === 'closed') return text(labels, 'Closed');
        if (error === 'sign_in' || status === 401) return text(labels, 'Sign in');
        if (error === 'access') return text(labels, 'Access');
        if (error === 'rate' || status === 429) return text(labels, 'Rate');
        return text(labels, 'Failed');
    }

    // Whether a refused press is sent again once with a fresh token: the
    // session was renewed while the page stayed open (signed in again by
    // "Remember me"), so the token the page read first is no longer the
    // session's.
    function retryWithNewToken(answer, tried) {
        return !tried && !!answer && answer.error === 'token';
    }

    // A button that must not be pressed again. A browser takes the focus from
    // the button it is on when that button is disabled, and the next Tab
    // starts at the top of the page: the one in use is only marked.
    function lock(button, on, focused) {
        var held = on && focused === button;
        button.disabled = on && !held;
        button.classList[held ? 'add' : 'remove']('disabled');
        if (held) button.setAttribute('aria-disabled', 'true'); else button.removeAttribute('aria-disabled');
    }

    function locked(button) {
        return button.disabled || button.getAttribute('aria-disabled') === 'true';
    }

    // The bar's filled part. Some themes set the bar's height to auto; the
    // fill's least height keeps such a bar open, and a bar with a height of
    // its own cuts what is taller.
    function drawFill(fill, course) {
        fill.style.width = percent(course) + '%';
        if (!fill.style.minHeight) fill.style.minHeight = '.75rem';
    }

    if (typeof module === 'object' && module.exports) {
        module.exports = { lock: lock, locked: locked, text: text, day: day, stateText: stateText, countText: countText, percent: percent, drawFill: drawFill,
            refusal: refusal, retryWithNewToken: retryWithNewToken };
        return;
    }

    var config = root.pgCourseConfig;
    var doc = root.document;
    if (!config || !config.door || !doc || !root.fetch) return;

    var labels = config.labels || {};
    var lang = doc.documentElement.getAttribute('lang') || undefined;
    var token = '';
    // The member the page was opened by, from the first answer; null before it.
    var person = null;

    function blocks(kind) {
        return Array.prototype.slice.call(doc.querySelectorAll('[data-pg-course="' + kind + '"]'));
    }

    function first(block, mark) {
        return block.querySelector('[' + mark + ']');
    }

    function show(block, on) {
        if (on) block.removeAttribute('hidden'); else block.setAttribute('hidden', '');
    }

    // A list drawn from its first item, the template the block carries:
    // the template is taken out of the list on the first fill and kept on
    // it for the next one (a press draws the list again), so the copies are
    // the list's only children and its first and last rows keep their
    // borders and corners; a copy is made per row.
    function fillList(block, rows, draw) {
        var list = first(block, 'data-pg-course-list');
        var item = list && (list.pgCourseItem || first(list, 'data-pg-course-item'));
        if (!item) return;
        list.pgCourseItem = item;
        if (item.parentNode) item.parentNode.removeChild(item);
        Array.prototype.slice.call(list.querySelectorAll('[data-pg-course-copy]')).forEach(function (el) { el.remove(); });
        rows.forEach(function (row) {
            var copy = item.cloneNode(true);
            copy.removeAttribute('hidden');
            copy.removeAttribute('data-pg-course-item');
            copy.setAttribute('data-pg-course-copy', '');
            draw(copy, row);
            list.appendChild(copy);
        });
    }

    // One row: a link (a plain text for a lesson that is not open) and its
    // badge.
    function drawRow(copy, name, url, badge, badgeClass) {
        var link = first(copy, 'data-pg-course-link');
        var mark = first(copy, 'data-pg-course-state');
        if (link) {
            link.textContent = name;
            if (url) {
                link.setAttribute('href', url);
            } else {
                link.removeAttribute('href');
                link.setAttribute('aria-disabled', 'true');
            }
        }
        if (mark) {
            mark.textContent = badge;
            mark.className = ('badge ' + (badgeClass || '')).trim();
            show(mark, badge !== '');
        }
    }

    function setName(block, course) {
        var name = first(block, 'data-pg-course-name');
        if (name) name.textContent = course.name;
    }

    // A link to the member's certificate after the progress line, once the
    // course is complete and gives one; drawn by the script, so the stored
    // block needs no place for it.
    function showCertificate(block, after, url) {
        var link = first(block, 'data-pg-course-certificate');
        if (!url) {
            if (link) link.remove();
            return;
        }
        if (!link) {
            link = doc.createElement('a');
            link.setAttribute('data-pg-course-certificate', '');
            link.className = 'd-inline-block mt-2';
            if (after && after.parentNode) after.parentNode.insertBefore(link, after.nextSibling);
            else block.appendChild(link);
        }
        link.href = url;
        link.textContent = text(labels, 'Certificate');
    }

    function fillProgress(course) {
        blocks('progress').forEach(function (block) {
            var on = !!(course && course.member);
            show(block, on);
            if (!on) return;
            setName(block, course);
            var bar = first(block, 'data-pg-course-bar');
            var fill = first(block, 'data-pg-course-fill');
            var count = first(block, 'data-pg-course-count');
            if (bar) {
                bar.setAttribute('aria-valuenow', String(percent(course)));
                bar.setAttribute('aria-valuetext', countText(labels, course));
            }
            if (fill) drawFill(fill, course);
            if (count) count.textContent = countText(labels, course);
            showCertificate(block, count || bar, course.certificate);
        });
    }

    function fillLessons(course) {
        blocks('lessons').forEach(function (block) {
            show(block, !!course);
            if (!course) return;
            setName(block, course);
            fillList(block, course.lessons, function (copy, lesson) {
                if (!course.member) {
                    drawRow(copy, lesson.name, '', '', '');
                    return;
                }
                var reachable = lesson.state === 'done' || lesson.state === 'open';
                drawRow(copy, lesson.name, reachable ? lesson.url : '', stateText(labels, lesson, lang, config.dayFirst === true), STATE_CLASS[lesson.state]);
            });
            var next = first(block, 'data-pg-course-next');
            if (next) {
                show(next, !!(course.member && course.next));
                if (course.member && course.next) {
                    next.setAttribute('href', course.next);
                    next.textContent = text(labels, 'Continue');
                }
            }
        });
    }

    function fillMine(mine) {
        blocks('mine').forEach(function (block) {
            show(block, Array.isArray(mine));
            if (!Array.isArray(mine)) return;
            fillList(block, mine, function (copy, row) {
                drawRow(copy, row.name, row.url, countText(labels, row), row.complete ? STATE_CLASS.done : 'bg-body-secondary text-body-secondary');
            });
            var empty = first(block, 'data-pg-course-empty');
            if (empty) show(empty, mine.length === 0);
        });
    }

    function setStatus(block, message) {
        var status = first(block, 'data-pg-course-status');
        if (status) {
            status.textContent = message;
            show(status, message !== '');
        }
    }

    function fillDone(course) {
        var lesson = course && course.member ? course.lesson : null;
        blocks('done').forEach(function (block) {
            show(block, !!lesson);
            if (!lesson) return;
            var button = first(block, 'data-pg-course-press');
            if (!button) return;
            lock(button, !!lesson.done, doc.activeElement);
            button.setAttribute('aria-pressed', lesson.done ? 'true' : 'false');
            button.textContent = text(labels, lesson.done ? 'Done' : 'Mark as done');
            button.setAttribute('data-pg-course-lesson', String(lesson.id));
        });
    }

    function fill(data) {
        var course = data && data.course ? data.course : null;
        fillDone(course);
        fillProgress(course);
        fillLessons(course);
        if (data && 'mine' in data) fillMine(data.mine); else fillMine(null);
    }

    function press(button, tried) {
        var block = button.closest('[data-pg-course="done"]');
        var body = new URLSearchParams();
        body.set('lesson', button.getAttribute('data-pg-course-lesson') || '');
        body.set('token', token);
        lock(button, true, doc.activeElement);
        root.fetch(config.door, { method: 'POST', credentials: 'same-origin', body: body })
            .then(function (res) {
                return res.json().then(function (answer) { return { ok: res.ok, status: res.status, answer: answer }; });
            })
            .then(function (got) {
                if (got.ok && got.answer && got.answer.done) {
                    // The page's blocks at once; "My courses" with the next
                    // view.
                    fillDone(got.answer.view);
                    fillProgress(got.answer.view);
                    fillLessons(got.answer.view);
                    load();
                    if (block) setStatus(block, text(labels, 'Lesson done.'));
                    return;
                }
                if (retryWithNewToken(got.answer, tried)) {
                    return load().then(function (fresh) {
                        if (fresh && fresh.error) {
                            lock(button, false);
                            if (block) setStatus(block, refusal(labels, fresh, 403));
                            return;
                        }
                        if (fresh && token) {
                            press(button, true);
                            return;
                        }
                        lock(button, false);
                        if (block) setStatus(block, refusal(labels, got.answer, got.status));
                    });
                }
                lock(button, false);
                if (block) setStatus(block, refusal(labels, got.answer, got.status));
            })
            .catch(function () {
                lock(button, false);
                if (block) setStatus(block, text(labels, 'Failed'));
            });
    }

    // The view of the page's course and the session's token; the promise
    // gives whether an answer came, or the refusal of a page another account
    // opened, which leaves the page as it is.
    function load() {
        return root.fetch(config.door + '?page=' + encodeURIComponent(config.page || 0), { credentials: 'same-origin', headers: person ? { 'X-Page-Person': person } : {} })
            .then(function (res) { return (res.ok || res.status === 403) ? res.json() : null; })
            .then(function (data) {
                if (data && data.error === 'person') return data;
                if (!data || data.error) return false;
                if (person === null) person = String(data.person || '');
                token = data.token || '';
                fill(data);
                return true;
            })
            .catch(function () { return false; });
    }

    doc.addEventListener('click', function (e) {
        var button = e.target && e.target.closest ? e.target.closest('[data-pg-course-press]') : null;
        if (!button) return;
        e.preventDefault();
        if (locked(button)) return;
        press(button, false);
    });

    // Brought back from the browser's history with another member signed in,
    // the page still shows the first one's course: it is loaded again.
    if (root.addEventListener) root.addEventListener('pageshow', function (e) {
        if (e.persisted && person) load().then(function (fresh) { if (fresh && fresh.error) root.location.reload(); });
    });

    if (doc.readyState === 'loading') doc.addEventListener('DOMContentLoaded', load); else load();
}(typeof window !== 'undefined' ? window : this));
