<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Find the app. A release install publishes this file into <site>/public and
// writes .ownbook-release.php beside it, which returns the folder of the active
// release (<site>/releases/<version>). A plain checkout has no pointer, and the
// app is the parent folder, as in any Laravel install.
$ownbookApp = dirname(__DIR__);
$ownbookPointer = __DIR__.'/.ownbook-release.php';
if (is_file($ownbookPointer)) {
    $ownbookTarget = require $ownbookPointer;
    $ownbookResolved = is_string($ownbookTarget) && $ownbookTarget !== '' ? realpath($ownbookTarget) : false;
    if ($ownbookResolved === false || ! is_file($ownbookResolved.'/bootstrap/app.php')) {
        http_response_code(500);
        exit('Ownbook cannot find its active release. Check public/.ownbook-release.php.');
    }
    $ownbookApp = $ownbookResolved;
}

$ownbookSite = basename(dirname($ownbookApp)) === 'releases' ? dirname($ownbookApp, 2) : null;
$ownbookStorage = $ownbookSite !== null && is_dir($ownbookSite.'/shared/storage')
    ? $ownbookSite.'/shared/storage'
    : $ownbookApp.'/storage';

// An update that the owner started from the dashboard: hand the request to the
// new release's own activation script before the old code loads.
if ($ownbookSite !== null
    && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
    && preg_match('~/ownbook-update/?$~', (string) strtok($_SERVER['REQUEST_URI'] ?? '', '?')) === 1
    && is_file($ownbookSite.'/shared/update/ticket.json')) {
    $ownbookTicket = json_decode((string) file_get_contents($ownbookSite.'/shared/update/ticket.json'), true);
    $ownbookNext = is_array($ownbookTicket) ? (string) ($ownbookTicket['release'] ?? '') : '';
    $ownbookActivator = $ownbookSite.'/releases/'.$ownbookNext.'/deploy/activate.php';
    if (preg_match('~\A[0-9A-Za-z][0-9A-Za-z.+_-]{0,63}\z~', $ownbookNext) === 1 && is_file($ownbookActivator)) {
        $ownbookUpdateSite = $ownbookSite;
        require $ownbookActivator;
        exit;
    }
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $ownbookStorage.'/framework/maintenance.php')) {
    require $maintenance;
}

// Not installed yet: send the visitor to the web installer before Laravel boots.
if (! file_exists($ownbookStorage.'/installed')) {
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    $uri = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');

    // Served through the root .htaccess (document root above public/): drop "/public".
    if ($base !== '' && $uri !== $base && ! str_starts_with($uri, $base.'/')) {
        $base = rtrim(str_replace('\\', '/', dirname($base)), '/');
    }

    header('Location: '.$base.'/install/', true, 302);
    exit;
}

// Register the Composer autoloader...
require $ownbookApp.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $ownbookApp.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
