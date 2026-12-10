<?php
declare(strict_types=1);

// Ingresso pubblico (httpdocs): passa ogni richiesta all'applicazione, che sta fuori dalla cartella pubblica.
// Viene copiato qui da bin/deploy.sh: non modificarlo sul server.
require dirname(__DIR__) . '/assovia-app/index.php';
