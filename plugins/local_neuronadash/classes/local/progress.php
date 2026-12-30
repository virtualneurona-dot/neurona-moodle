<?php
namespace local_neuronadash\local;

defined('MOODLE_INTERNAL') || die();

/**
 * What every student of a course has done and what is still missing, activity by activity.
 *
 * An activity counts when Moodle can tell whether it was done: it has completion tracking, or it is an
 * assignment (submitted or graded) or a quiz (finished attempt). The rest is left out of the sums.
 */
class progress {

    const DONE = 'done';           // Completed.
    const SENT = 'sent';           // Handed in, waiting for the teacher.
    const PENDING = 'pending';     // Not done yet, still on time (or without a date).
    const LATE = 'late';           // Not done and the date has passed.
    const FAILED = 'failed';       // Handed in and graded below the required grade.
    const NA = 'na';               // Does not apply to this student (restricted to other groups).

    /** @var \stdClass */
    public $course;
    /** @var \cm_info[] Activities that count, in course order. */
    public $cms = [];
    /** @var int Visible activities left out because nothing tells whether they were done. */
    public $untracked = 0;
    /** @var \stdClass[] */
    public $students = [];
    /** @var array[] userid => cmid => state */
    protected $states = [];
    /** @var array[] userid => cmid => due date */
    protected $dues = [];

    public function __construct(\stdClass $course, string $userfields) {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $this->course = $course;
        $this->students = $this->visible_students(data::students($course->id, $userfields));
        $tracking = !empty($CFG->enablecompletion) && $course->enablecompletion;
        foreach (get_fast_modinfo($course)->get_cms() as $cm) {
            if (!$cm->visible || $cm->deletioninprogress) {
                continue;
            }
            if (($tracking && $cm->completion != COMPLETION_TRACKING_NONE) || in_array($cm->modname, ['assign', 'quiz'], true)) {
                $this->cms[$cm->id] = $cm;
            } else if ($cm->has_view()) {
                $this->untracked++;
            }
        }
        if ($this->cms && $this->students) {
            $this->load($tracking);
        }
    }

    /** Teachers restricted to their own groups see only the students of those groups. */
    protected function visible_students(array $students): array {
        global $USER;
        $context = \context_course::instance($this->course->id);
        if (groups_get_course_groupmode($this->course) != SEPARATEGROUPS || has_capability('moodle/site:accessallgroups', $context)) {
            return $students;
        }
        $allowed = [];
        foreach (groups_get_all_groups($this->course->id, $USER->id) as $g) {
            $allowed += groups_get_members($g->id, 'u.id');
        }
        return array_intersect_key($students, $allowed);
    }

    protected function load(bool $tracking): void {
        global $DB;
        $now = time();
        [$cmsql, $cmparams] = $DB->get_in_or_equal(array_keys($this->cms), SQL_PARAMS_NAMED, 'cm');

        // Completion saved by Moodle.
        $completion = [];
        if ($tracking) {
            $rs = $DB->get_recordset_select('course_modules_completion', "coursemoduleid $cmsql", $cmparams, '',
                'id, coursemoduleid, userid, completionstate');
            foreach ($rs as $r) {
                $completion[$r->userid][$r->coursemoduleid] = (int) $r->completionstate;
            }
            $rs->close();
        }

        // Work handed in.
        $byinstance = ['assign' => [], 'quiz' => []];
        foreach ($this->cms as $cm) {
            if (isset($byinstance[$cm->modname])) {
                $byinstance[$cm->modname][$cm->instance] = $cm->id;
            }
        }
        $groups = $this->group_members();
        [$sent, $graded] = $this->assign_work($byinstance['assign'], $groups);
        $attempts = $this->quiz_attempts($byinstance['quiz']);
        $duefor = $this->due_dates($byinstance, $groups);

        $info = [];
        foreach ($this->cms as $cm) {
            $tracked = $tracking && $cm->completion != COMPLETION_TRACKING_NONE;
            $applies = $this->students;
            if (!empty($cm->availability)) {
                $applies = (new \core_availability\info_module($cm))->filter_user_list($this->students);
            }
            foreach ($this->students as $uid => $u) {
                if (!isset($applies[$uid])) {
                    $this->states[$uid][$cm->id] = self::NA;
                    continue;
                }
                $issent = isset($sent[$cm->id][$uid]);
                $isgraded = isset($graded[$cm->id][$uid]);
                if ($tracked) {
                    $state = $completion[$uid][$cm->id] ?? COMPLETION_INCOMPLETE;
                    $done = in_array($state, [COMPLETION_COMPLETE, COMPLETION_COMPLETE_PASS], true)
                        || ($state != COMPLETION_INCOMPLETE && empty($cm->completionpassgrade));
                } else if ($cm->modname === 'assign') {
                    $done = $issent || $isgraded;
                } else {
                    $done = isset($attempts[$cm->id][$uid]);
                }
                $failed = $tracked && !empty($cm->completionpassgrade)
                    && in_array($state, [COMPLETION_COMPLETE_FAIL, COMPLETION_COMPLETE_FAIL_HIDDEN]);
                $due = $duefor($cm->id, $uid);
                $this->dues[$uid][$cm->id] = $due;
                if ($done) {
                    $this->states[$uid][$cm->id] = self::DONE;
                } else if ($failed) {
                    $this->states[$uid][$cm->id] = self::FAILED;
                } else if ($issent && !$isgraded) {
                    $this->states[$uid][$cm->id] = self::SENT;
                } else {
                    $this->states[$uid][$cm->id] = $due && $due < $now ? self::LATE : self::PENDING;
                }
            }
        }
    }

    /** groupid => [userid => true], and the groups of every student. */
    protected function group_members(): array {
        global $DB;
        $members = [];
        $rs = $DB->get_recordset_sql("SELECT gm.id, gm.groupid, gm.userid FROM {groups_members} gm
                                        JOIN {groups} g ON g.id = gm.groupid WHERE g.courseid = ?", [$this->course->id]);
        foreach ($rs as $r) {
            $members[$r->groupid][$r->userid] = true;
        }
        $rs->close();
        return $members;
    }

    protected function assign_work(array $instances, array $groups): array {
        global $DB;
        $sent = $graded = [];
        if (!$instances) {
            return [$sent, $graded];
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($instances), SQL_PARAMS_NAMED, 'as');
        $rs = $DB->get_recordset_sql("SELECT s.id, s.assignment, s.userid, s.groupid FROM {assign_submission} s
                                       WHERE s.assignment $in AND s.latest = 1 AND s.status = :st", $params + ['st' => 'submitted']);
        foreach ($rs as $r) {
            $cmid = $instances[$r->assignment];
            if ($r->userid) {
                $sent[$cmid][$r->userid] = true;
            } else if ($r->groupid) {
                $sent[$cmid] = ($sent[$cmid] ?? []) + ($groups[$r->groupid] ?? []);
            }
        }
        $rs->close();
        $rs = $DB->get_recordset_sql("SELECT g.id, g.assignment, g.userid FROM {assign_grades} g
                                       WHERE g.assignment $in AND g.grade >= 0", $params);
        foreach ($rs as $r) {
            $graded[$instances[$r->assignment]][$r->userid] = true;
        }
        $rs->close();
        return [$sent, $graded];
    }

    protected function quiz_attempts(array $instances): array {
        global $DB;
        $out = [];
        if (!$instances) {
            return $out;
        }
        [$in, $params] = $DB->get_in_or_equal(array_keys($instances), SQL_PARAMS_NAMED, 'qz');
        $rs = $DB->get_recordset_sql("SELECT DISTINCT quiz, userid FROM {quiz_attempts}
                                       WHERE quiz $in AND preview = 0 AND state = :st", $params + ['st' => 'finished']);
        foreach ($rs as $r) {
            $out[$instances[$r->quiz]][$r->userid] = true;
        }
        $rs->close();
        return $out;
    }

    /**
     * Due date of an activity for a student, with the exceptions given to people or groups (the most generous wins).
     */
    protected function due_dates(array $byinstance, array $groups): callable {
        global $DB;
        $base = $user = $group = [];
        // Dates other activities publish in the calendar, and the expected completion date.
        $bymodule = [];
        foreach ($this->cms as $cm) {
            $bymodule[$cm->modname . '-' . $cm->instance] = $cm->id;
            $base[$cm->id] = (int) $cm->completionexpected;
        }
        $events = $DB->get_records_select('event', "courseid = ? AND userid IS NOT NULL AND groupid = 0 AND eventtype IN ('due', 'close')",
            [$this->course->id], 'timestart', 'id, modulename, instance, timestart');
        foreach ($events as $e) {
            $cmid = $bymodule[$e->modulename . '-' . $e->instance] ?? 0;
            if ($cmid) {
                $base[$cmid] = (int) $e->timestart;
            }
        }
        foreach (['assign' => ['assign', 'duedate', 'assign_overrides', 'assignid'],
                  'quiz' => ['quiz', 'timeclose', 'quiz_overrides', 'quiz']] as $mod => [$table, $field, $overrides, $fk]) {
            if (!$byinstance[$mod]) {
                continue;
            }
            [$in, $params] = $DB->get_in_or_equal(array_keys($byinstance[$mod]), SQL_PARAMS_NAMED, 'du');
            foreach ($DB->get_records_select($table, "id $in", $params, '', "id, $field") as $r) {
                if ($r->$field) {
                    $base[$byinstance[$mod][$r->id]] = (int) $r->$field;
                }
            }
            foreach ($DB->get_records_select($overrides, "$fk $in AND $field IS NOT NULL", $params) as $r) {
                $cmid = $byinstance[$mod][$r->$fk];
                if ($r->userid) {
                    $user[$cmid][$r->userid] = (int) $r->$field;
                } else if ($r->groupid) {
                    foreach ($groups[$r->groupid] ?? [] as $uid => $unused) {
                        $new = (int) $r->$field;
                        $old = $group[$cmid][$uid] ?? null;
                        $group[$cmid][$uid] = $old === null ? $new : (!$old || !$new ? 0 : max($old, $new));
                    }
                }
            }
        }
        $extension = [];
        if ($byinstance['assign']) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($byinstance['assign']), SQL_PARAMS_NAMED, 'ex');
            $rs = $DB->get_recordset_select('assign_user_flags', "assignment $in AND extensionduedate > 0", $params, '',
                'id, assignment, userid, extensionduedate');
            foreach ($rs as $r) {
                $extension[$byinstance['assign'][$r->assignment]][$r->userid] = (int) $r->extensionduedate;
            }
            $rs->close();
        }
        return function(int $cmid, int $uid) use ($base, $user, $group, $extension): int {
            $due = $user[$cmid][$uid] ?? $group[$cmid][$uid] ?? $base[$cmid];
            return $due ? max($due, $extension[$cmid][$uid] ?? 0) : 0;
        };
    }

    /* ---------------------------------------------------------------------------------------- */

    public function state(int $userid, int $cmid): string {
        return $this->states[$userid][$cmid] ?? self::NA;
    }

    public function due(int $userid, int $cmid): int {
        return $this->dues[$userid][$cmid] ?? 0;
    }

    /** Sums for a student: how many activities in every state, and the percentage done. */
    public function student(int $userid): array {
        $n = array_fill_keys([self::DONE, self::SENT, self::PENDING, self::LATE, self::FAILED, self::NA], 0);
        foreach ($this->cms as $cm) {
            $n[$this->state($userid, $cm->id)]++;
        }
        return $this->sums($n);
    }

    /** The same sums for an activity. */
    public function activity(int $cmid): array {
        $n = array_fill_keys([self::DONE, self::SENT, self::PENDING, self::LATE, self::FAILED, self::NA], 0);
        foreach ($this->students as $uid => $u) {
            $n[$this->state($uid, $cmid)]++;
        }
        return $this->sums($n);
    }

    protected function sums(array $n): array {
        $n['total'] = $n[self::DONE] + $n[self::SENT] + $n[self::PENDING] + $n[self::LATE] + $n[self::FAILED];
        $n['missing'] = $n[self::PENDING] + $n[self::LATE] + $n[self::FAILED];
        // Rounded down, so that 100 % means that nothing is left.
        $n['percent'] = $n['total'] ? (int) floor(100 * $n[self::DONE] / $n['total']) : 0;
        return $n;
    }
}
