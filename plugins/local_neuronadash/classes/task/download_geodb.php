<?php
namespace local_neuronadash\task;

defined('MOODLE_INTERNAL') || die();

/**
 * First download of the location database, queued when the plugin is installed or upgraded.
 */
class download_geodb extends \core\task\adhoc_task {
    public function execute() {
        $ok = \local_neuronadash\local\geodb::update();
        mtrace($ok ? 'DB-IP City Lite downloaded.' : 'DB-IP City Lite download failed: '
            . get_config('local_neuronadash', 'geodberror'));
    }
}
