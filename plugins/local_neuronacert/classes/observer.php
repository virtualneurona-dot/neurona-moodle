<?php
namespace local_neuronacert;

defined('MOODLE_INTERNAL') || die();

use local_neuronacert\local\issuer;

/**
 * Queues the automatic certificate when a student completes the course or the final grade changes.
 */
class observer {

    protected static function queue(int $userid, int $courseid): void {
        global $DB;
        if (!$userid || !$DB->record_exists('local_neuronacert_course', ['courseid' => $courseid, 'auto' => 1])
                || issuer::current($userid, $courseid)) {
            return;
        }
        $task = new task\issue();
        $task->set_custom_data(['userid' => $userid, 'courseid' => $courseid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    public static function completed(\core\event\course_completed $event): void {
        self::queue((int) $event->relateduserid, (int) $event->courseid);
    }

    public static function graded(\core\event\user_graded $event): void {
        global $DB;
        // Only when the course was already completed: the grade may arrive after the completion.
        if ($DB->record_exists_select('course_completions', 'userid = ? AND course = ? AND timecompleted > 0',
                [$event->relateduserid, $event->courseid])) {
            self::queue((int) $event->relateduserid, (int) $event->courseid);
        }
    }

    public static function course_deleted(\core\event\course_deleted $event): void {
        global $DB;
        // The certificates already issued stay: the students keep them.
        $DB->delete_records('local_neuronacert_course', ['courseid' => $event->objectid]);
    }
}
