<?php

return [
    /**
     * Pool of icons that label trees can be identified with if they share the same name
     */
    'icons' => [
        'anchor',
        'award',
        'binoculars',
        'book-open',
        'bug',
        'camera',
        'compass',
        'feather-alt',
        'fish',
        'flask',
        'globe-americas',
        'leaf',
        'magnet',
        'microscope',
        'paw',
        'rocket',
        'seedling',
        'ship',
        'sun',
        'tree',
    ],

    /*
    | Options for the WoRMS SOAP client (php.net/manual/soapclient.soapclient.php)
    */
    'soap_options' => [
        'proxy_host' => null,
        'proxy_port' => null,
        'proxy_login' => null,
        'proxy_password' => null,
    ],
];
