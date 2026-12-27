<?php
namespace local_neuronadash\local;

defined('MOODLE_INTERNAL') || die();

/**
 * Read-only queries used by the dashboard page and the summary block.
 */
class data {

    /** Successful and failed login events. */
    const LOGIN_OK = '\\core\\event\\user_loggedin';
    const LOGIN_FAILED = '\\core\\event\\user_login_failed';

    /* -------------------------------------------------------------------------------------------
     * Platform (site administrators / managers)
     * ----------------------------------------------------------------------------------------- */

    /**
     * Users active in the last N minutes.
     *
     * @return array [count, records]
     */
    public static function online_users(int $minutes, int $limit = 30): array {
        global $DB, $CFG;
        $since = time() - max(1, $minutes) * MINSECS;
        $where = 'u.lastaccess > :since AND u.deleted = 0 AND u.suspended = 0 AND u.id <> :guest';
        $params = ['since' => $since, 'guest' => (int) $CFG->siteguest];
        $count = $DB->count_records_sql("SELECT COUNT(1) FROM {user} u WHERE $where", $params);
        $fields = \core_user\fields::for_userpic()->get_sql('u', false, '', '', false)->selects;
        $users = $DB->get_records_sql("SELECT $fields, u.lastaccess, u.lastip
                                         FROM {user} u
                                        WHERE $where
                                     ORDER BY u.lastaccess DESC", $params, 0, $limit);
        return [$count, $users];
    }

    /**
     * Recent login attempts (successful and failed) with the users involved.
     *
     * @return array [total in the period, log records, users indexed by id]
     */
    public static function logins(int $since, int $page, int $perpage): array {
        global $DB;
        [$insql, $params] = $DB->get_in_or_equal([self::LOGIN_OK, self::LOGIN_FAILED], SQL_PARAMS_NAMED);
        $params['since'] = $since;
        $where = "eventname $insql AND timecreated >= :since";
        $total = $DB->count_records_select('logstore_standard_log', $where, $params);
        $logs = $DB->get_records_select('logstore_standard_log', $where, $params, 'timecreated DESC, id DESC',
            'id, eventname, userid, ip, timecreated, other', $page * $perpage, $perpage);
        $userids = [];
        foreach ($logs as $log) {
            if ($log->userid) {
                $userids[$log->userid] = $log->userid;
            }
        }
        $users = [];
        if ($userids) {
            $fields = \core_user\fields::for_userpic()->get_sql('u', false, '', '', false)->selects;
            [$uin, $uparams] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
            $users = $DB->get_records_sql("SELECT $fields FROM {user} u WHERE u.id $uin", $uparams);
        }
        return [$total, $logs, $users];
    }

    /**
     * Successful logins per day for the last N days (index 0 = oldest day).
     */
    public static function logins_per_day(int $days): array {
        global $DB;
        $start = usergetmidnight(time()) - ($days - 1) * DAYSECS;
        // The bucket is computed in a subquery so the GROUP BY works the same in PostgreSQL and MySQL.
        $rows = $DB->get_records_sql("SELECT d.daynum, COUNT(1) AS total
                                        FROM (SELECT FLOOR((timecreated - :start) / 86400) AS daynum
                                                FROM {logstore_standard_log}
                                               WHERE eventname = :ev AND timecreated >= :start2) d
                                    GROUP BY d.daynum",
            ['start' => $start, 'start2' => $start, 'ev' => self::LOGIN_OK]);
        $out = [];
        for ($d = 0; $d < $days; $d++) {
            $out[$d] = ['time' => $start + $d * DAYSECS, 'total' => 0];
        }
        foreach ($rows as $row) {
            $d = (int) $row->daynum;
            if (isset($out[$d])) {
                $out[$d]['total'] = (int) $row->total;
            }
        }
        return array_values($out);
    }

    public static function count_logins(int $since, bool $failed = false, int $until = 0): int {
        global $DB;
        $where = 'eventname = :ev AND timecreated >= :since';
        $params = ['ev' => $failed ? self::LOGIN_FAILED : self::LOGIN_OK, 'since' => $since];
        if ($until) {
            $where .= ' AND timecreated < :until';
            $params['until'] = $until;
        }
        return $DB->count_records_select('logstore_standard_log', $where, $params);
    }

    /**
     * Active students of the given courses who have not entered that course in the last N days.
     *
     * @return array courseid => number of inactive students, plus 'total' => distinct inactive students
     */
    public static function inactive_students(array $courseids, int $days): array {
        $since = time() - $days * DAYSECS;
        $out = ['total' => 0];
        $users = [];
        foreach ($courseids as $cid) {
            $last = self::course_last_access($cid);
            $n = 0;
            foreach (self::students($cid) as $uid => $unused) {
                if (empty($last[$uid]) || (int) $last[$uid] < $since) {
                    $n++;
                    $users[$uid] = true;
                }
            }
            $out[$cid] = $n;
        }
        $out['total'] = count($users);
        return $out;
    }

    public static function count_new_users(int $since): int {
        global $DB;
        return $DB->count_records_select('user', 'deleted = 0 AND timecreated >= :since', ['since' => $since]);
    }

    /* -------------------------------------------------------------------------------------------
     * Teaching (courses where the user has a teacher role)
     * ----------------------------------------------------------------------------------------- */

    /**
     * Role short names that count as "teacher", from the plugin settings.
     */
    public static function teacher_roles(): array {
        $raw = (string) get_config('local_neuronadash', 'teacherroles');
        $roles = array_filter(array_map('trim', explode(',', $raw)));
        return $roles ?: ['editingteacher', 'teacher'];
    }

    /**
     * Visible-to-the-user courses where the user is enrolled with one of the teacher roles.
     *
     * @return \stdClass[] indexed by course id
     */
    public static function teaching_courses(int $userid): array {
        $roles = self::teacher_roles();
        $courses = enrol_get_users_courses($userid, true, 'id, fullname, shortname, visible, startdate', 'fullname ASC');
        $out = [];
        foreach ($courses as $course) {
            $context = \context_course::instance($course->id);
            foreach (get_user_roles($context, $userid, false) as $ra) {
                if (in_array($ra->shortname, $roles, true)) {
                    $out[$course->id] = $course;
                    break;
                }
            }
        }
        return $out;
    }

    /**
     * Active students (users with the student-only capability moodle/course:isincompletionreports).
     */
    public static function students(int $courseid, string $fields = 'u.id'): array {
        $context = \context_course::instance($courseid);
        return get_enrolled_users($context, 'moodle/course:isincompletionreports', 0, $fields, null, 0, 0, true);
    }

    /**
     * Assignments with submissions waiting to be graded, the ones with the latest submission first.
     */
    public static function pending_grading(array $courseids): array {
        global $DB;
        if (!$courseids) {
            return [];
        }
        $moduleid = $DB->get_field('modules', 'id', ['name' => 'assign']);
        if (!$moduleid) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $params['moduleid'] = $moduleid;
        $params['submitted'] = 'submitted';
        $sql = "SELECT a.id, a.name, a.course, a.duedate, cm.id AS cmid, COUNT(s.id) AS pending,
                       MAX(s.timemodified) AS newest
                  FROM {assign} a
                  JOIN {course_modules} cm ON cm.instance = a.id AND cm.module = :moduleid AND cm.deletioninprogress = 0
                  JOIN {assign_submission} s ON s.assignment = a.id AND s.latest = 1 AND s.status = :submitted
                       AND s.userid <> 0
             LEFT JOIN {assign_grades} g ON g.assignment = a.id AND g.userid = s.userid
                       AND g.attemptnumber = s.attemptnumber
                 WHERE a.course $insql AND a.grade <> 0
                   AND (g.id IS NULL OR g.grade IS NULL OR g.grade < 0 OR g.timemodified < s.timemodified)
              GROUP BY a.id, a.name, a.course, a.duedate, cm.id
              ORDER BY MAX(s.timemodified) DESC, a.id DESC";
        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Whether mod_attendance is installed.
     */
    public static function attendance_available(): bool {
        if (!brand::enabled('enableattendance')) {
            return false;
        }
        global $DB;
        return $DB->get_manager()->table_exists('attendance_sessions')
            && $DB->record_exists('modules', ['name' => 'attendance']);
    }

    /**
     * Attendance sessions in the teacher's courses.
     *
     * @param string $mode 'untaken' (past sessions not taken yet) or 'upcoming' (next 7 days)
     */
    public static function attendance_sessions(array $courseids, string $mode, int $limit = 12): array {
        global $DB;
        if (!$courseids || !self::attendance_available()) {
            return [];
        }
        $moduleid = $DB->get_field('modules', 'id', ['name' => 'attendance']);
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $params['moduleid'] = $moduleid;
        $now = time();
        if ($mode === 'untaken') {
            $cond = 'ss.sessdate < :now AND ss.sessdate > :since AND (ss.lasttaken IS NULL OR ss.lasttaken = 0)';
            $params += ['now' => $now, 'since' => $now - 60 * DAYSECS];
            $order = 'ss.sessdate DESC';
        } else {
            $cond = 'ss.sessdate >= :now AND ss.sessdate < :until';
            $params += ['now' => $now, 'until' => $now + 7 * DAYSECS];
            $order = 'ss.sessdate ASC';
        }
        $sql = "SELECT ss.id, ss.sessdate, ss.duration, ss.description, a.name, a.course, cm.id AS cmid
                  FROM {attendance_sessions} ss
                  JOIN {attendance} a ON a.id = ss.attendanceid
                  JOIN {course_modules} cm ON cm.instance = a.id AND cm.module = :moduleid AND cm.deletioninprogress = 0
                 WHERE a.course $insql AND $cond
              ORDER BY $order";
        return $DB->get_records_sql($sql, $params, 0, $limit);
    }

    /**
     * Average attendance (0-100) per course, from taken sessions. Courses without data are omitted.
     */
    public static function attendance_rate(array $courseids): array {
        global $DB;
        if (!$courseids || !self::attendance_available()) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($courseids, SQL_PARAMS_NAMED);
        $sql = "SELECT a.course, SUM(st.grade) AS points, SUM(mx.maxgrade) AS maxpoints
                  FROM {attendance_log} l
                  JOIN {attendance_sessions} ss ON ss.id = l.sessionid
                  JOIN {attendance} a ON a.id = ss.attendanceid
                  JOIN {attendance_statuses} st ON st.id = l.statusid
                  JOIN (SELECT attendanceid, MAX(grade) AS maxgrade
                          FROM {attendance_statuses}
                         WHERE deleted = 0
                      GROUP BY attendanceid) mx ON mx.attendanceid = a.id
                 WHERE a.course $insql
              GROUP BY a.course";
        $out = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            if ((float) $row->maxpoints > 0) {
                $out[$row->course] = (int) round(100 * (float) $row->points / (float) $row->maxpoints);
            }
        }
        return $out;
    }

    /**
     * Time spent in a course by each active student, estimated from the standard log:
     * consecutive actions closer than $gap seconds belong to the same session.
     *
     * @return array userid => ['total' => seconds, 'sessions' => n, 'actions' => n]
     */
    public static function dedication(int $courseid, int $since, int $gap): array {
        global $DB;
        $students = self::students($courseid);
        if (!$students) {
            return [];
        }
        $out = [];
        foreach ($students as $id => $unused) {
            $out[$id] = ['total' => 0, 'sessions' => 0, 'actions' => 0];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($students), SQL_PARAMS_NAMED);
        $params += ['courseid' => $courseid, 'since' => $since];
        $rs = $DB->get_recordset_sql("SELECT id, userid, timecreated
                                        FROM {logstore_standard_log}
                                       WHERE courseid = :courseid AND timecreated >= :since AND userid $insql
                                    ORDER BY userid, timecreated", $params);
        $current = null;
        $prev = 0;
        foreach ($rs as $row) {
            $uid = (int) $row->userid;
            $t = (int) $row->timecreated;
            if ($uid !== $current) {
                $current = $uid;
                $prev = 0;
            }
            $out[$uid]['actions']++;
            if ($prev && ($t - $prev) <= $gap) {
                $out[$uid]['total'] += $t - $prev;
            } else {
                $out[$uid]['sessions']++;
            }
            $prev = $t;
        }
        $rs->close();
        return $out;
    }

    /**
     * Last access of each user to a course.
     */
    public static function course_last_access(int $courseid): array {
        global $DB;
        return $DB->get_records_menu('user_lastaccess', ['courseid' => $courseid], '', 'userid, timeaccess');
    }
}
