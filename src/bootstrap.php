<?php
declare(strict_types=1);

// Avvio comune a sito e script da riga di comando: caricamento classi, configurazione, log.

use Assovia\Core\Config;
use Assovia\Core\Env;
use Assovia\Core\Logger;

if (defined('ASSOVIA_ROOT')) return;
define('ASSOVIA_ROOT', dirname(__DIR__));

require ASSOVIA_ROOT . '/vendor/autoload.php';
require __DIR__ . '/helpers.php';

Env::load(ASSOVIA_ROOT . '/.env');
date_default_timezone_set(Config::timezone());
Logger::boot(ASSOVIA_ROOT . '/storage/logs', Config::debug());
