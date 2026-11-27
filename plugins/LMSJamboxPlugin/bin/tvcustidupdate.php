<?php
/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2024 LMS Developers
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

ini_set('error_reporting', E_ALL & ~E_NOTICE & ~E_DEPRECATED);

$parameters = array(
    'config-file:' => 'C:',
    'quiet' => 'q',
    'help' => 'h',
    'version' => 'v',
    'incremental' => 'i',
    'customer-external-id' => 'e',
    'division:' => null,
);

$long_to_shorts = array();
foreach ($parameters as $long => $short) {
    $long = str_replace(':', '', $long);
    if (isset($short)) {
        $short = str_replace(':', '', $short);
    }
    $long_to_shorts[$long] = $short;
}

$options = getopt(
    implode(
        '',
        array_filter(
            array_values($parameters),
            function ($value) {
                return isset($value);
            }
        )
    ),
    array_keys($parameters)
);

foreach (array_flip(array_filter($long_to_shorts, function ($value) {
    return isset($value);
})) as $short => $long) {
    if (array_key_exists($short, $options)) {
        $options[$long] = $options[$short];
        unset($options[$short]);
    }
}

if (array_key_exists('version', $options)) {
    print <<<EOF
tvcustidupdate.php
(C) 2001-2024 LMS Developers

EOF;
    exit(0);
}

if (array_key_exists('help', $options)) {
    print <<<EOF
tvcustidupdate.php
(C) 2001-2024 LMS Developers

-C, --config-file=/etc/lms/lms.ini      alternate config file (default: /etc/lms/lms.ini);
-h, --help                      print this help and exit;
-v, --version                   print version info and exit;
-q, --quiet                     suppress any output, except errors
-i, --incremental               determine customer external identifiers only for
                                customers which does not have it yet
-e, --customer-external-id      determine customer external identifiers using SSN and TEN
    --division=<shortname>
                                limit customer updates to those which belong to specified
                                division

EOF;
    exit(0);
}

$quiet = array_key_exists('quiet', $options);
if (!$quiet) {
    print <<<EOF
tvcustidupdate.php
(C) 2001-2024 LMS Developers

EOF;
}

if (array_key_exists('config-file', $options)) {
    $CONFIG_FILE = $options['config-file'];
} else {
    $CONFIG_FILE = DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'lms' . DIRECTORY_SEPARATOR . 'lms.ini';
}

if (!$quiet) {
    echo "Using file " . $CONFIG_FILE . " as config." . PHP_EOL;
}

if (!is_readable($CONFIG_FILE)) {
    die("Unable to read configuration file [" . $CONFIG_FILE . "]!" . PHP_EOL);
}

define('CONFIG_FILE', $CONFIG_FILE);

$CONFIG = (array) parse_ini_file($CONFIG_FILE, true);

// Check for configuration vars and set default values
$CONFIG['directories']['sys_dir'] = (!isset($CONFIG['directories']['sys_dir']) ? getcwd() : $CONFIG['directories']['sys_dir']);
$CONFIG['directories']['lib_dir'] = (!isset($CONFIG['directories']['lib_dir']) ? $CONFIG['directories']['sys_dir'] . DIRECTORY_SEPARATOR . 'lib' : $CONFIG['directories']['lib_dir']);
$CONFIG['directories']['plugin_dir'] = (!isset($CONFIG['directories']['plugin_dir']) ? $CONFIG['directories']['sys_dir'] . DIRECTORY_SEPARATOR . 'plugins' : $CONFIG['directories']['plugin_dir']);
$CONFIG['directories']['plugins_dir'] = $CONFIG['directories']['plugin_dir'];

define('SYS_DIR', $CONFIG['directories']['sys_dir']);
define('LIB_DIR', $CONFIG['directories']['lib_dir']);
define('PLUGIN_DIR', $CONFIG['directories']['plugin_dir']);
define('PLUGINS_DIR', $CONFIG['directories']['plugin_dir']);

// Load autoloader
$composer_autoload_path = SYS_DIR . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
if (file_exists($composer_autoload_path)) {
    require_once $composer_autoload_path;
} else {
    die("Composer autoload not found. Run 'composer install' command from LMS directory and try again. More information at https://getcomposer.org/" . PHP_EOL);
}

// Init database

$DB = null;

try {
    $DB = LMSDB::getInstance();
} catch (Exception $ex) {
    trigger_error($ex->getMessage(), E_USER_WARNING);
    // can't work without database
    die("Fatal error: cannot connect to database!" . PHP_EOL);
}

$AUTH = null;
$SYSLOG = null;

$LMS = new LMS($DB, $AUTH, $SYSLOG);

if (isset($options['division'])) {
    if ($DB->ResourceExists('uiconfig.divisionid', LMSDB::RESOURCE_TYPE_COLUMN)) {
        $divisionid = $LMS->getDivisionIdByShortName($options['division']);
        if (!empty($divisionid)) {
            ConfigHelper::setFilter($divisionid);
        }
    } else {
        die('--division parameter is not supported in your LMS+ version' . PHP_EOL);
    }
} else {
    $divisionid = null;
}

$LMSTV = new LMSTV($DB, $AUTH, $SYSLOG);

$LMSTV->setDivision($divisionid);

$customers = $LMSTV->CustomerList();

$customer_external_id = isset($options['customer-external-id']);
$incremental = isset($options['incremental']);

if (empty($customers)) {
    die(($quiet ? '' : 'Brak klientów z SGT – pomijam aktualizację powiązań.' . PHP_EOL));
}

if (!$incremental) {
    // clear all local <-> SGT customer bindings
    $DB->Execute(
        'UPDATE customers SET tv_cust_number = NULL'
        . ($divisionid ? ' WHERE divisionid = ' . $divisionid : '')
    );
}

foreach ($customers as $key => $r) {
    if ($incremental && $DB->GetOne('SELECT 1 FROM customers WHERE tv_cust_number = ?', array($r['cust_number']))) {
        continue;
    }
    if (empty($r['cust_external_id'])) {
        echo 'Klient pobrany z SGT (' . $r['cust_number'] . ') nie ma powiązania z klientem w LMS.' . PHP_EOL;
        if ($customer_external_id) {
            $cust_external_id = null;
            $ssn = preg_replace('/[^0-9]/', '', $r['cust_pesel']);
            $ten = preg_replace('/[^0-9]/', '', $r['cust_nip']);
            if (!empty($ssn) && !preg_match('/^0+$/', $ssn)) {
                echo 'Dopasowuję klienta w LMS na podstawie PESEL (' . $ssn . ').' . PHP_EOL;
                $matches = $DB->GetCol(
                    'SELECT id FROM customers WHERE REPLACE(ssn, \' \', \'\') = ?' . ($divisionid ? ' AND divisionid = ' . $divisionid : ''),
                    array($ssn)
                );
                if (is_array($matches) && count($matches) === 1) {
                    $cust_external_id = $matches[0];
                } elseif (is_array($matches) && count($matches) > 1) {
                    echo 'Wieloznaczne dopasowanie PESEL – pomijam.' . PHP_EOL;
                }
            } elseif (!empty($ten)) {
                echo 'Dopasowuję klienta w LMS na podstawie NIP (' . $ten . ').' . PHP_EOL;
                $matches = $DB->GetCol(
                    'SELECT id FROM customers WHERE REPLACE(REPLACE(ten, \' \', \'\'), \'-\', \'\') = ?' . ($divisionid ? ' AND divisionid = ' . $divisionid : ''),
                    array($ten)
                );
                if (is_array($matches) && count($matches) === 1) {
                    $cust_external_id = $matches[0];
                } elseif (is_array($matches) && count($matches) > 1) {
                    echo 'Wieloznaczne dopasowanie NIP – pomijam.' . PHP_EOL;
                }
            }
            if ($cust_external_id) {
                echo 'Dopasowano klienta w LMS (' . $cust_external_id . ').' . PHP_EOL;
                $r['cust_external_id'] = $cust_external_id;
                $LMSTV->CustomerUpdateExternalID($r);
            } else {
                echo 'Brak dopasowania!' . PHP_EOL;
            }
        }
    } else {
        echo 'Tworzę powiązanie klienta w LMS (' . $r['cust_external_id'] . ') z klientem pobranym z SGT (' . $r['cust_number'] . ').' . PHP_EOL;
        if (preg_match('/^[0-9]+$/', $r['cust_external_id'])) {
            $DB->Execute(
                'UPDATE customers SET tv_cust_number = ? WHERE id = ?' . ($divisionid ? ' AND divisionid = ' . $divisionid : ''),
                array(
                    $r['cust_number'],
                    $r['cust_external_id'],
                )
            );
        } elseif ($DB->ResourceExists('customerextids', LMSDB::RESOURCE_TYPE_TABLE)) {
            $DB->Execute(
                'UPDATE customers SET tv_cust_number = ?
                WHERE id = (SELECT customerid FROM customerextids WHERE extid = ? LIMIT 1)'
                . ($divisionid ? ' AND divisionid = ' . $divisionid : ''),
                array(
                    $r['cust_number'],
                    $r['cust_external_id'],
                )
            );
        } elseif ($DB->ResourceExists('customers.extid', LMSDB::RESOURCE_TYPE_COLUMN)) {
            $DB->Execute(
                'UPDATE customers SET tv_cust_number = ? WHERE extid = ?' . ($divisionid ? ' AND divisionid = ' . $divisionid : ''),
                array(
                    $r['cust_number'],
                    $r['cust_external_id'],
                )
            );
        } else {
            echo 'Brak wsparcia dla zewnętrznego identyfikatora klienta w tej wersji LMS.' . PHP_EOL;
        }
    }
}
