<?php
defined('MOODLE_INTERNAL') || die();

$plugin->component = 'block_neuronadash';
$plugin->version   = 2026122701;
$plugin->requires  = 2024100700; // Moodle 4.5 or later.
$plugin->maturity  = MATURITY_STABLE;
$plugin->release   = '1.2.0';
$plugin->dependencies = ['local_neuronadash' => 2026122701];
