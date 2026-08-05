<?php
/**
 * Energy System Builder - main configuration.
 *
 * APP_FOLDER is the only place the folder name "esb" is hardcoded.
 * If you rename the deployment folder, change this constant (and the
 * folder name on disk) and every generated link/asset path updates.
 */
define('APP_FOLDER', 'esb');
define('APP_NAME', 'Energy System Builder');
define('APP_SHORT_NAME', 'ESB');
define('OWNER_NAME', 'gridbuilders.org');
define('OWNER_URL', 'gridbuilders.org');

// How many rows to show per page on the Presets browser (panels, batteries,
// locations, etc). Bump this if you'd rather scroll a longer single page.
define('PRESETS_PER_PAGE', 10);

// Environment: 'production' or 'development'
define('APP_ENV', getenv('ESB_ENV') ?: 'production');

// ---------------------------------------------------------------------
// Database configuration
// Prefer environment variables in production; these are just defaults
// so the app runs out of the box in a typical shared-hosting setup.
// ---------------------------------------------------------------------
define('DB_DRIVER', getenv('ESB_DB_DRIVER') ?: 'mysql'); // 'mysql' or 'sqlite'
define('DB_HOST', getenv('ESB_DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('ESB_DB_PORT') ?: '3306');
define('DB_NAME', getenv('ESB_DB_NAME') ?: '');
define('DB_USER', getenv('ESB_DB_USER') ?: '');
define('DB_PASS', getenv('ESB_DB_PASS') ?: '');

// Only used when DB_DRIVER = 'sqlite' (handy for local development/testing
// without a MySQL server installed - the app code is identical either way
// because it only talks to the database through PDO).
define('DB_SQLITE_PATH', __DIR__ . '/data/esb.sqlite');

// Base URL path the app is served from, e.g. '/esb'. Auto-derived from
// APP_FOLDER so links keep working if you rename the folder.
define('BASE_URL', '/' . APP_FOLDER);

// ---------------------------------------------------------------------
// Error reporting
// ---------------------------------------------------------------------
if (APP_ENV === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', '0');
}

// ---------------------------------------------------------------------
// Sessions
// ---------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', '1');
    ini_set('session.use_strict_mode', '1');
    session_start();
}

date_default_timezone_set('America/Chicago');
