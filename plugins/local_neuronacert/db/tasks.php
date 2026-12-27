<?php
defined('MOODLE_INTERNAL') || die();

$tasks = [[
    'classname' => 'local_neuronacert\task\sweep', 'blocking' => 0,
    'minute' => 'R', 'hour' => '*', 'day' => '*', 'month' => '*', 'dayofweek' => '*',
]];
