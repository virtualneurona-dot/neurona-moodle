<?php
defined('MOODLE_INTERNAL') || die();

$observers = [
    ['eventname' => '\core\event\course_completed', 'callback' => '\local_neuronacert\observer::completed'],
    ['eventname' => '\core\event\user_graded', 'callback' => '\local_neuronacert\observer::graded'],
    ['eventname' => '\core\event\course_deleted', 'callback' => '\local_neuronacert\observer::course_deleted'],
];
