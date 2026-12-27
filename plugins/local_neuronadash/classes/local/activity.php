<?php
namespace local_neuronadash\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Turns standard log records into readable actions ("Viewed the assignment «Task 1» in English B1").
 */
class activity {

    const C = 'local_neuronadash';

    /** Event class => [string key of the verb, category]. */
    const VERBS = [
        '\\core\\event\\user_loggedin' => ['act_login', 'login'],
        '\\core\\event\\user_loggedout' => ['act_logout', 'login'],
        '\\core\\event\\user_login_failed' => ['act_loginfailed', 'alert'],
        '\\core\\event\\course_viewed' => ['act_courseviewed', 'course'],
        '\\core\\event\\dashboard_viewed' => ['act_dashboard', 'nav'],
        '\\core\\event\\user_profile_viewed' => ['act_profile', 'nav'],
        '\\core\\event\\course_module_completion_updated' => ['act_completion', 'done'],
        '\\core\\event\\course_completed' => ['act_coursecompleted', 'done'],
        '\\gradereport_user\\event\\grade_report_viewed' => ['act_grades', 'nav'],
        '\\gradereport_overview\\event\\grade_report_viewed' => ['act_grades', 'nav'],
        '\\core\\event\\calendar_event_created' => ['act_calendar', 'nav'],
        '\\mod_assign\\event\\submission_status_viewed' => ['act_assign_view', 'view'],
        '\\mod_assign\\event\\assessable_submitted' => ['act_assign_submitted', 'submit'],
        '\\mod_assign\\event\\submission_form_viewed' => ['act_assign_form', 'view'],
        '\\assignsubmission_file\\event\\submission_created' => ['act_assign_upload', 'submit'],
        '\\assignsubmission_file\\event\\submission_updated' => ['act_assign_upload', 'submit'],
        '\\assignsubmission_onlinetext\\event\\submission_created' => ['act_assign_text', 'submit'],
        '\\assignsubmission_onlinetext\\event\\submission_updated' => ['act_assign_text', 'submit'],
        '\\mod_assign\\event\\feedback_viewed' => ['act_assign_feedback', 'view'],
        '\\mod_quiz\\event\\attempt_started' => ['act_quiz_started', 'quiz'],
        '\\mod_quiz\\event\\attempt_submitted' => ['act_quiz_submitted', 'submit'],
        '\\mod_quiz\\event\\attempt_reviewed' => ['act_quiz_reviewed', 'quiz'],
        '\\mod_quiz\\event\\attempt_summary_viewed' => ['act_quiz_summary', 'quiz'],
        '\\mod_quiz\\event\\attempt_viewed' => ['act_quiz_answering', 'quiz'],
        '\\mod_forum\\event\\discussion_created' => ['act_forum_discussion', 'forum'],
        '\\mod_forum\\event\\post_created' => ['act_forum_post', 'forum'],
        '\\mod_forum\\event\\discussion_viewed' => ['act_forum_read', 'forum'],
        '\\mod_book\\event\\chapter_viewed' => ['act_book_chapter', 'view'],
        '\\mod_lesson\\event\\lesson_started' => ['act_lesson_started', 'view'],
        '\\mod_lesson\\event\\lesson_ended' => ['act_lesson_ended', 'done'],
        '\\mod_lesson\\event\\question_answered' => ['act_lesson_answer', 'quiz'],
        '\\mod_scorm\\event\\sco_launched' => ['act_scorm', 'view'],
        '\\mod_h5pactivity\\event\\statement_received' => ['act_h5p', 'quiz'],
        '\\mod_choice\\event\\answer_created' => ['act_choice', 'submit'],
        '\\mod_feedback\\event\\response_submitted' => ['act_feedback', 'submit'],
        '\\mod_attendance\\event\\attendance_taken_by_student' => ['act_attendance_self', 'done'],
        '\\core\\event\\message_sent' => ['act_message', 'forum'],
    ];

    /** @var \course_modinfo[] */
    protected static $modinfo = [];
    /** @var string[] */
    protected static $coursenames = [];

    /**
     * Readable description of one log record.
     *
     * @return array verb, category, course, activity, type
     */
    public static function describe(\stdClass $log): array {
        $event = (string) $log->eventname;
        if (isset(self::VERBS[$event])) {
            [$key, $category] = self::VERBS[$event];
            $verb = get_string($key, self::C);
        } else if (substr($event, -strlen('\\event\\course_module_viewed')) === '\\event\\course_module_viewed') {
            $verb = get_string('act_viewed', self::C);
            $category = 'view';
        } else {
            $verb = self::event_name($event);
            $category = ((string) ($log->crud ?? '')) === 'r' ? 'view' : 'other';
        }

        $course = '';
        if (!empty($log->courseid) && (int) $log->courseid !== SITEID) {
            $course = self::course_name((int) $log->courseid);
        }
        $activity = '';
        $type = '';
        if ((int) $log->contextlevel === CONTEXT_MODULE && !empty($log->courseid)) {
            [$activity, $type] = self::module((int) $log->courseid, (int) $log->contextinstanceid);
        }
        return ['verb' => $verb, 'category' => $category, 'course' => $course, 'activity' => $activity, 'type' => $type,
            'typelc' => self::lower_noun($type)];
    }

    /**
     * "Tarea" -> "tarea", but "BigBlueButton", "H5P" or "SCORM" stay as they are.
     */
    protected static function lower_noun(string $type): string {
        if ($type === '' || preg_match('/\p{Lu}/u', \core_text::substr($type, 1))) {
            return $type;
        }
        return \core_text::strtolower($type);
    }

    /**
     * One line of text: "Viewed · Assignment «Task 1» · English B1".
     */
    public static function line(array $d): string {
        $parts = [$d['verb']];
        if ($d['activity'] !== '') {
            $parts[] = ($d['type'] !== '' ? $d['type'] . ' ' : '') . '«' . $d['activity'] . '»';
        }
        if ($d['course'] !== '') {
            $parts[] = $d['course'];
        }
        return implode(' · ', $parts);
    }

    protected static function event_name(string $class): string {
        if (class_exists($class) && is_subclass_of($class, '\\core\\event\\base')) {
            try {
                return $class::get_name();
            } catch (\Throwable $e) {
                return $class;
            }
        }
        return $class;
    }

    protected static function course_name(int $courseid): string {
        if (!array_key_exists($courseid, self::$coursenames)) {
            try {
                $course = get_course($courseid);
                self::$coursenames[$courseid] = format_string($course->fullname, true,
                    ['context' => \context_course::instance($courseid)]);
            } catch (\Throwable $e) {
                self::$coursenames[$courseid] = get_string('deletedcourse', self::C);
            }
        }
        return self::$coursenames[$courseid];
    }

    /**
     * [activity name, activity type] of a course module, or a "deleted activity" label.
     */
    protected static function module(int $courseid, int $cmid): array {
        try {
            if (!isset(self::$modinfo[$courseid])) {
                self::$modinfo[$courseid] = get_fast_modinfo($courseid, -1);
            }
            $cm = self::$modinfo[$courseid]->get_cm($cmid);
            return [$cm->get_formatted_name(), get_string('modulename', $cm->modname)];
        } catch (\Throwable $e) {
            return [get_string('deletedactivity', self::C), ''];
        }
    }

    /* ---------------------------------------------------------------------------------------- */

    /**
     * Where clause for the log records of one user (optionally restricted to some courses).
     */
    public static function user_where(int $userid, int $since, ?array $courseids): array {
        global $DB;
        $where = 'l.userid = :userid AND l.timecreated >= :since AND l.anonymous = 0';
        $params = ['userid' => $userid, 'since' => $since];
        if ($courseids !== null) {
            if (!$courseids) {
                $courseids = [-1];
            }
            [$insql, $inparams] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED, 'c');
            $where .= " AND l.courseid $insql";
            $params += $inparams;
        }
        return [$where, $params];
    }

    const FIELDS = 'l.id, l.eventname, l.crud, l.contextlevel, l.contextinstanceid, l.courseid, l.timecreated, l.ip, l.userid';

    /**
     * Summary of a user's activity: totals and per course.
     */
    public static function user_summary(int $userid, int $since, ?array $courseids, int $gap): array {
        global $DB;
        [$where, $params] = self::user_where($userid, $since, $courseids);
        $rs = $DB->get_recordset_sql("SELECT " . self::FIELDS . " FROM {logstore_standard_log} l
                                       WHERE $where ORDER BY l.timecreated ASC, l.id ASC", $params);
        $total = ['actions' => 0, 'logins' => 0, 'seconds' => 0, 'sessions' => 0, 'last' => 0, 'submissions' => 0];
        $courses = [];
        $prev = 0;
        $prevcourse = [];
        foreach ($rs as $log) {
            $t = (int) $log->timecreated;
            $total['actions']++;
            $total['last'] = max($total['last'], $t);
            if ($log->eventname === data::LOGIN_OK) {
                $total['logins']++;
            }
            $cat = isset(self::VERBS[$log->eventname]) ? self::VERBS[$log->eventname][1] : '';
            if ($prev && $t - $prev <= $gap) {
                $total['seconds'] += $t - $prev;
            } else {
                $total['sessions']++;
            }
            $prev = $t;
            $cid = (int) $log->courseid;
            if ($cid && $cid !== SITEID) {
                if (!isset($courses[$cid])) {
                    $courses[$cid] = ['actions' => 0, 'modules' => [], 'submissions' => 0, 'seconds' => 0, 'last' => 0];
                }
                $c = &$courses[$cid];
                $c['actions']++;
                $c['last'] = max($c['last'], $t);
                if ((int) $log->contextlevel === CONTEXT_MODULE) {
                    $c['modules'][(int) $log->contextinstanceid] = true;
                }
                if ($cat === 'submit') {
                    $c['submissions']++;
                    $total['submissions']++;
                }
                $p = $prevcourse[$cid] ?? 0;
                if ($p && $t - $p <= $gap) {
                    $c['seconds'] += $t - $p;
                }
                $prevcourse[$cid] = $t;
                unset($c);
            }
        }
        $rs->close();
        return [$total, $courses];
    }

    /**
     * Most recent log records of a user (newest first).
     */
    public static function user_timeline(int $userid, int $since, ?array $courseids, int $limit, int $offset = 0): array {
        global $DB;
        [$where, $params] = self::user_where($userid, $since, $courseids);
        return $DB->get_records_sql("SELECT " . self::FIELDS . " FROM {logstore_standard_log} l
                                      WHERE $where ORDER BY l.timecreated DESC, l.id DESC", $params, $offset, $limit);
    }

    public static function user_count(int $userid, int $since, ?array $courseids): int {
        global $DB;
        [$where, $params] = self::user_where($userid, $since, $courseids);
        return $DB->count_records_sql("SELECT COUNT(1) FROM {logstore_standard_log} l WHERE $where", $params);
    }

    /**
     * Every course of the platform (for course filters), sorted by name.
     *
     * @return array id => formatted name
     */
    public static function all_courses(): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records_select('course', 'id <> :site', ['site' => SITEID], 'fullname', 'id, fullname') as $c) {
            $out[(int) $c->id] = format_string($c->fullname, true, ['context' => \context_course::instance($c->id)]);
            self::$coursenames[(int) $c->id] = $out[(int) $c->id];
        }
        return $out;
    }

    /**
     * Short ASCII piece of a file name for a course ("B1_Intensivo").
     */
    public static function course_slug(int $courseid): string {
        global $DB;
        $short = (string) $DB->get_field('course', 'shortname', ['id' => $courseid]);
        return trim(preg_replace('/[^A-Za-z0-9_-]+/', '_', \core_text::specialtoascii($short)), '_') ?: 'curso' . $courseid;
    }

    /* ---------------------------------------------------------------------------------------- */

    /**
     * SQL fragment: the user has the student role somewhere.
     */
    protected static function student_sql(string $useralias, int $courseid = 0): string {
        $incourse = '';
        if ($courseid) {
            // Student of that very course (role given in the course context).
            $incourse = ' AND ra.contextid = ' . (int) \context_course::instance($courseid)->id;
        }
        return "EXISTS (SELECT 1 FROM {role_assignments} ra JOIN {role} r ON r.id = ra.roleid
                         WHERE ra.userid = $useralias AND r.shortname = 'student'$incourse)";
    }

    /**
     * Common filter of the platform-wide activity queries.
     */
    protected static function overview_where(int $since, bool $onlystudents, int $courseid): array {
        $where = 'l.timecreated >= :since AND l.userid > 0 AND l.anonymous = 0';
        $params = ['since' => $since];
        if ($courseid) {
            $where .= ' AND l.courseid = :courseid';
            $params['courseid'] = $courseid;
        }
        if ($onlystudents) {
            $where .= ' AND ' . self::student_sql('l.userid', $courseid);
        }
        return [$where, $params];
    }

    /**
     * Activity per user in the period (one row per user, most recent first).
     *
     * @return array [total users, rows]
     */
    public static function users_overview(int $since, bool $onlystudents, int $page, int $perpage, int $courseid = 0): array {
        global $DB;
        [$where, $params] = self::overview_where($since, $onlystudents, $courseid);
        $total = $DB->count_records_sql("SELECT COUNT(DISTINCT l.userid) FROM {logstore_standard_log} l WHERE $where", $params);
        $params['login'] = data::LOGIN_OK;
        $params['modlevel'] = CONTEXT_MODULE;
        $rows = $DB->get_records_sql("SELECT l.userid, COUNT(1) AS actions,
                                             SUM(CASE WHEN l.eventname = :login THEN 1 ELSE 0 END) AS logins,
                                             COUNT(DISTINCT CASE WHEN l.courseid > 1 THEN l.courseid END) AS courses,
                                             COUNT(DISTINCT CASE WHEN l.contextlevel = :modlevel THEN l.contextinstanceid END) AS modules,
                                             MAX(l.timecreated) AS lastaction
                                        FROM {logstore_standard_log} l
                                       WHERE $where
                                    GROUP BY l.userid
                                    ORDER BY MAX(l.timecreated) DESC", $params, $page * $perpage, $perpage);
        return [$total, $rows];
    }

    /**
     * Streams every log record of the period for export (all users or only students).
     */
    public static function export_all(int $since, bool $onlystudents, int $courseid = 0): \moodle_recordset {
        global $DB;
        [$where, $params] = self::overview_where($since, $onlystudents, $courseid);
        $namefields = implode(', ', array_map(function($f) {
            return 'u.' . $f;
        }, \core_user\fields::get_name_fields()));
        return $DB->get_recordset_sql("SELECT " . self::FIELDS . ", u.email, u.idnumber, $namefields
                                         FROM {logstore_standard_log} l
                                         JOIN {user} u ON u.id = l.userid
                                        WHERE $where
                                     ORDER BY l.userid, l.timecreated", $params);
    }
}
