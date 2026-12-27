<?php
namespace local_neuronacert\task;

defined('MOODLE_INTERNAL') || die();

/** Catches the students who met the conditions before the automatic mode was turned on, or got their ID number later. */
class sweep extends \core\task\scheduled_task {
    public function get_name() {
        return get_string('task_sweep', 'local_neuronacert');
    }

    public function execute() {
        global $DB;
        $rs = $DB->get_recordset_sql("SELECT cc.id, cc.userid, cc.course
              FROM {course_completions} cc
              JOIN {local_neuronacert_course} c ON c.courseid = cc.course AND c.auto = 1
              JOIN {user} u ON u.id = cc.userid AND u.deleted = 0
         LEFT JOIN {local_neuronacert_issue} i ON i.userid = cc.userid AND i.courseid = cc.course AND i.kind = 'own'
             WHERE cc.timecompleted > 0 AND i.id IS NULL");
        foreach ($rs as $r) {
            try {
                if (\local_neuronacert\local\issuer::auto((int) $r->userid, (int) $r->course)) {
                    mtrace("  user $r->userid, course $r->course: issued");
                }
            } catch (\Throwable $e) {
                mtrace("  user $r->userid, course $r->course: " . $e->getMessage());
            }
        }
        $rs->close();
    }
}
