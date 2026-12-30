<?php
defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_neuronacert';
$plugin->version   = 2026122900;
$plugin->requires  = 2024100700; // Moodle 4.5 or later.
$plugin->maturity  = MATURITY_BETA;
$plugin->release   = '0.2.2';
$plugin->dependencies = ['local_neuronadash' => 2026122701];
