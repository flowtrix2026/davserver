<?php
// FlowDAV Beispielkonfiguration.
// Nach config/flowdav.php kopieren (nicht in Git, nie im Webroot). Nur Platzhalter.
return [
    'vendor_autoload' => __DIR__ . '/../Baikal-0.13.1/baikal/vendor/autoload.php',
    'schema_dir' => __DIR__ . '/../Baikal-0.13.1/baikal/Core/Resources/Db',
    'allow_insecure_loopback' => false,
    'tenants' => [
        'dav.kunde-muster.de' => [
            'name' => 'Musterfirma',
            'dsn' => 'mysql:host=DB-HOST;dbname=DB-NAME;charset=utf8mb4',
            'user' => 'DB-BENUTZER',
            'password' => 'DB-PASSWORT',
            // Optional, fuer "Passwort vergessen" und Einladungen. 'url' ist die feste Adresse dieser Installation.
            // 'url' => 'https://dav.kunde-muster.de',
            // 'mail' => [
            //     'host' => 'SMTP-SERVER',
            //     'port' => 465,
            //     'security' => 'tls', // oder 'starttls' (Port 587)
            //     'user' => 'SMTP-BENUTZER',
            //     'password' => 'SMTP-PASSWORT',
            //     'from' => 'kalender@kunde-muster.de',
            // ],
        ],
    ],
];
