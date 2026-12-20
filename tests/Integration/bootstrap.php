<?php
/**
 * SPDX-FileCopyrightText: 2026 The Nextcloud Vereinsverwaltung contributors <https://github.com/ghostsailorgit/nextcloud-vereinsverwaltung>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/*
 * Boots Nextcloud for the CI scripts in this folder and makes sure a broken run cannot look like a good one:
 * lib/base.php installs an exception handler that only writes to nextcloud.log, and PHP then exits with 0.
 * Here an uncaught exception is printed to STDERR and exits with 1, and so does every end without finish().
 */

declare(strict_types=1);

/** The only way to end a script on purpose; any other end (exit, fatal error) counts as a failure. */
function finish(int $code): never {
    $GLOBALS['finished'] = true;
    exit($code);
}

function failUncaught(\Throwable $e): never {
    fwrite(STDERR, 'FAIL: uncaught ' . $e::class . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine() . "\n" . $e->getTraceAsString() . "\n");
    finish(1);
}

// registered before lib/base.php, so that an exit in there is noticed as well
register_shutdown_function(function (): void {
    if ($GLOBALS['finished'] ?? false) {
        return;
    }
    $error = error_get_last();
    fwrite(STDERR, 'FAIL: the script ended early' . ($error === null ? '' : ", last PHP error: {$error['message']} at {$error['file']}:{$error['line']}") . "\n");
    // exit() skips the remaining shutdown functions: run it after Nextcloud's own (log, temporary files, locks)
    register_shutdown_function(static fn () => exit(1));
});

try {
    require dirname(__DIR__, 4) . '/lib/base.php';
} catch (\Throwable $e) {
    failUncaught($e);
}
set_exception_handler(failUncaught(...));
