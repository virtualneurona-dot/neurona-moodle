<?php
defined('MOODLE_INTERNAL') || die();

$definitions = [
    // Approximate location of an IP address (city, country), from the local GeoLite2 database.
    'iplocation' => [
        'mode' => cache_store::MODE_APPLICATION,
        'simplekeys' => true,
        'simpledata' => true,
        'ttl' => 30 * DAYSECS,
    ],
];
