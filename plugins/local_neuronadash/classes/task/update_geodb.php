<?php
namespace local_neuronadash\task;

defined('MOODLE_INTERNAL') || die();

/**
 * Monthly update of the free DB-IP City Lite database used for approximate locations.
 */
class update_geodb extends \core\task\scheduled_task {
    public function get_name() {
        return get_string('task_updategeodb', 'local_neuronadash');
    }

    public function execute() {
        $ok = \local_neuronadash\local\geodb::update();
        mtrace($ok ? 'DB-IP City Lite is up to date.' : 'DB-IP City Lite not updated: '
            . get_config('local_neuronadash', 'geodberror'));
    }
}
