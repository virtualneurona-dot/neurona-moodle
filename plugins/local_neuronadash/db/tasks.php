<?php
defined('MOODLE_INTERNAL') || die();

$tasks = [
    [
        // DB-IP publishes a new database at the beginning of each month.
        'classname' => 'local_neuronadash\task\update_geodb',
        'blocking' => 0,
        'minute' => 'R',
        'hour' => 'R',
        'day' => '3',
        'month' => '*',
        'dayofweek' => '*',
    ],
];
