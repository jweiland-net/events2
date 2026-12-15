<?php

/*
 * This file is part of the package jweiland/events2.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

$EM_CONF[$_EXTKEY] = [
    'title' => 'Events 2',
    'description' => 'Create single and recurring events',
    'category' => 'plugin',
    'author' => 'Stefan Froemken',
    'author_email' => 'projects@jweiland.net',
    'author_company' => 'jweiland.net',
    'state' => 'stable',
    'version' => '12.0.5',
    'constraints' => [
        'depends' => [
            'typo3' => '14.3.0-14.3.99',
            'form' => '14.3.0-14.3.99',
            'reactions' => '14.3.0-14.3.99',
        ],
        'conflicts' => [
        ],
        'suggests' => [
            'checkfaluploads' => '6.0.0-6.99.99',
            'maps2' => '12.0.0-0.0.0',
            'rte_ckeditor' => '',
            'solr' => '13.0.1-0.0.0',
        ],
    ],
];
