<?php
namespace local_neuronacert\task;

defined('MOODLE_INTERNAL') || die();

/** Issues one automatic certificate. */
class issue extends \core\task\adhoc_task {
    public function execute() {
        $d = $this->get_custom_data();
        \local_neuronacert\local\issuer::auto((int) $d->userid, (int) $d->courseid);
    }
}
