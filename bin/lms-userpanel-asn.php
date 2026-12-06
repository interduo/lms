#!/usr/bin/env php
<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2026 LMS Developers
 *
 *  Please, see the doc/AUTHORS for more information about authors!
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 *  $Id$
 */

$script_help = <<<EOF
Refreshes IP address to AS number data used by userpanel to detect logins
from many different networks (userpanel.login_asn_limit). Data come from
RIPE RIS (https://www.ris.ripe.net/dumps/) and are kept in the userpanel-asn
subdirectory of directories.cache_dir. If the update fails previous data are
kept and the script exits with error.

Example cron:
  30 4 * * * /usr/bin/php /path/to/lms/bin/lms-userpanel-asn.php
EOF;

require_once('script-options.php');

ini_set('memory_limit', '512M');
umask(022);
openlog('lms-userpanel-asn', LOG_PID, LOG_DAEMON);

define('CACHE_DIR', $CONFIG['directories']['cache_dir'] ?? SYS_DIR . DIRECTORY_SEPARATOR . 'cache');
require_once(($CONFIG['directories']['userpanel_dir'] ?? SYS_DIR . DIRECTORY_SEPARATOR . 'userpanel') . DIRECTORY_SEPARATOR . 'lib' . DIRECTORY_SEPARATOR . 'AsnDatabase.class.php');

$sources = [
    4 => ['https://www.ris.ripe.net/dumps/riswhoisdump.IPv4.gz', 100000],
    6 => ['https://www.ris.ripe.net/dumps/riswhoisdump.IPv6.gz', 20000],
];
$directory = AsnDatabase::getDirectory();
$temporaryFiles = [];

function fail($message)
{
    global $temporaryFiles;

    foreach ($temporaryFiles as $file) {
        @unlink($file);
    }
    syslog(LOG_ERR, 'update failed, keeping previous data: ' . $message);
    fwrite(STDERR, 'update failed, keeping previous data: ' . $message . PHP_EOL);
    exit(1);
}

if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
    fail('cannot create ' . $directory);
}
if (!is_writable($directory)) {
    fail('directory ' . $directory . ' is not writable');
}

$context = stream_context_create(['http' => ['timeout' => 120]]);
foreach ($sources as $family => [$url, $minimumPrefixes]) {
    $dumpFile = $directory . DIRECTORY_SEPARATOR . 'riswhoisdump.IPv' . $family . '.gz.new';
    $temporaryFiles[] = $dumpFile;
    $dump = @file_get_contents($url, false, $context);
    if ($dump === false || file_put_contents($dumpFile, $dump) === false) {
        fail('cannot download ' . $url);
    }
    unset($dump);

    $newFile = AsnDatabase::getFile($family) . '.new';
    $temporaryFiles[] = $newFile;
    try {
        $count = AsnDatabase::convertDump($dumpFile, $family, $newFile, $minimumPrefixes);
    } catch (RuntimeException $e) {
        fail($e->getMessage());
    }
    @unlink($dumpFile);

    if (!isset($options['quiet'])) {
        echo 'IPv' . $family . ': ' . $count . ' address ranges' . PHP_EOL;
    }
}

foreach (array_keys($sources) as $family) {
    if (!rename(AsnDatabase::getFile($family) . '.new', AsnDatabase::getFile($family))) {
        fail('cannot replace ' . AsnDatabase::getFile($family));
    }
}
