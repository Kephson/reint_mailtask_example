<?php /** @noinspection PhpUndefinedVariableInspection */

/* * *************************************************************
 * Extension Manager/Repository config file for ext: "reint_mailtask_example"
 * ************************************************************* */

$EM_CONF[$_EXTKEY] = array(
    'title' => 'Scheduler mail task example',
    'description' => 'An example scheduler task with mail send out with Fluid-templates and multilanguage support.',
    'version' => '3.0.0',
    'category' => 'plugin',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.0-13.4.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
    'state' => 'test',
    'author' => 'Ephraim Härer',
    'author_email' => 'ephraim.haerer@renolit.com',
    'autoload' => [
        'psr-4' => [
            'RENOLIT\\ReintMailtaskExample\\' => 'Classes',
        ],
    ],
);
