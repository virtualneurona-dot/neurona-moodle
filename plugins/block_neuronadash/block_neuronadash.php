<?php
defined('MOODLE_INTERNAL') || die();

use local_neuronadash\local\dashboard;

/**
 * Summary of the Neurona dashboard with a link to the full page.
 */
class block_neuronadash extends block_base {

    public function init() {
        $this->title = get_string('pluginname', 'block_neuronadash');
    }

    public function applicable_formats() {
        return ['my' => true, 'site' => true, 'site-index' => true];
    }

    public function has_config() {
        return false;
    }

    /**
     * Only the people who can open the dashboard (administrators, managers and teachers of a course) get this block.
     */
    protected static function allowed(): bool {
        global $USER;
        static $cache = [];
        if (!isloggedin() || isguestuser()) {
            return false;
        }
        if (!isset($cache[$USER->id])) {
            $cache[$USER->id] = (new dashboard($USER))->has_access();
        }
        return $cache[$USER->id];
    }

    /**
     * Not offered in "Add a block" to anybody else.
     */
    public function user_can_addto($page) {
        return self::allowed() && parent::user_can_addto($page);
    }

    /**
     * Nothing at all is drawn for anybody else, not even the empty frame that the edit mode shows.
     */
    public function get_content_for_output($output) {
        return self::allowed() ? parent::get_content_for_output($output) : null;
    }

    public function get_content() {
        global $USER, $OUTPUT;
        if ($this->content !== null) {
            return $this->content;
        }
        $this->content = new stdClass();
        $this->content->text = '';
        $this->content->footer = '';
        if (!self::allowed()) {
            return $this->content;
        }
        $dash = new dashboard($USER);
        $this->content->text = $OUTPUT->render_from_template('block_neuronadash/summary', $dash->summary());
        return $this->content;
    }
}
