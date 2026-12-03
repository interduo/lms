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
        if (empty($divisionid)) {
            die('Unknown division: ' . $options['division'] . PHP_EOL);
        }
        ConfigHelper::setFilter($divisionid);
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

if ($customers === null) {
    die(($quiet ? '' : 'Błąd pobierania listy klientów z SGT – pomijam aktualizację powiązań.' . PHP_EOL));
}

if (empty($customers)) {
    die(($quiet ? '' : 'Brak klientów z SGT – pomijam aktualizację powiązań.' . PHP_EOL));
}

$log = function ($message) use ($quiet) {
    if (!$quiet) {
        echo $message . PHP_EOL;
    }
};

/**
 * Match LMS customer by PESEL then NIP (unique match only). Tries NIP when PESEL is absent or unmatched.
 */
$matchByPeselOrNip = function ($r) use ($DB, $divisionid, $log) {
    $cust_external_id = null;
    $ssn = preg_replace('/[^0-9]/', '', isset($r['cust_pesel']) ? $r['cust_pesel'] : '');
    $ten = preg_replace('/[^0-9]/', '', isset($r['cust_nip']) ? $r['cust_nip'] : '');
    $div_sql = $divisionid ? ' AND divisionid = ' . intval($divisionid) : '';

    $pesel_ambiguous = false;
    if (!empty($ssn) && !preg_match('/^0+$/', $ssn)) {
        $log('Dopasowuję klienta w LMS na podstawie PESEL (' . $ssn . ').');
        $matches = $DB->GetCol(
            'SELECT id FROM customers
            WHERE REPLACE(REPLACE(REPLACE(ssn, \' \', \'\'), \'-\', \'\'), \'\t\', \'\') = ?'
            . $div_sql,
            array($ssn)
        );
        if (is_array($matches) && count($matches) === 1) {
            return $matches[0];
        }
        if (is_array($matches) && count($matches) > 1) {
            $log('Wieloznaczne dopasowanie PESEL – pomijam.');
            // Do not fall through to NIP — ambiguous identity
            $pesel_ambiguous = true;
        }
        // 0 PESEL matches → try NIP below
    }

    if (!$pesel_ambiguous && !empty($ten)) {
        $log('Dopasowuję klienta w LMS na podstawie NIP (' . $ten . ').');
        $matches = $DB->GetCol(
            'SELECT id FROM customers
            WHERE REPLACE(REPLACE(REPLACE(ten, \' \', \'\'), \'-\', \'\'), \'\t\', \'\') = ?'
            . $div_sql,
            array($ten)
        );
        if (is_array($matches) && count($matches) === 1) {
            return $matches[0];
        }
        if (is_array($matches) && count($matches) > 1) {
            $log('Wieloznaczne dopasowanie NIP – pomijam.');
        }
    }

    return null;
};

// Full sync: do NOT wipe upfront (avoids permanent unbind when SGT row has no external id).
// Bindings not confirmed in this run are cleared at the end.
$bound_numbers = array();

foreach ($customers as $key => $r) {
    $cust_number = isset($r['cust_number']) ? (string) $r['cust_number'] : '';
    if ($cust_number === '') {
        continue;
    }

    $expected_lms_id = null;
    if (!empty($r['cust_external_id'])) {
        $expected_lms_id = $LMSTV->resolveLmsCustomerIdByExternalId($r['cust_external_id'], $divisionid);
    }

    if ($incremental) {
        $current_owner = $DB->GetOne(
            'SELECT id FROM customers WHERE tv_cust_number = ?' . ($divisionid ? ' AND divisionid = ' . intval($divisionid) : '') . ' LIMIT 1',
            array($cust_number)
        );
        // Skip only when already correctly bound to the expected LMS customer
        if ($current_owner && $expected_lms_id && (int) $current_owner === (int) $expected_lms_id) {
            $bound_numbers[$cust_number] = true;
            continue;
        }
        // Also skip when bound and SGT has no external id yet (unless -e will try to fix)
        if ($current_owner && empty($r['cust_external_id']) && !$customer_external_id) {
            $bound_numbers[$cust_number] = true;
            continue;
        }
    }

    if (empty($r['cust_external_id'])) {
        $log('Klient pobrany z SGT (' . $cust_number . ') nie ma powiązania z klientem w LMS.');
        if ($customer_external_id) {
            $matched_id = $matchByPeselOrNip($r);
            if ($matched_id) {
                $log('Dopasowano klienta w LMS (' . $matched_id . ').');
                $r['cust_external_id'] = $matched_id;
                if ($LMSTV->CustomerUpdateExternalID($r, $divisionid)) {
                    $bound_numbers[$cust_number] = true;
                } else {
                    $log('Nie udało się zapisać powiązania dla SGT ' . $cust_number . ' / LMS ' . $matched_id . '.');
                }
            } else {
                $log('Brak dopasowania!');
            }
        }
        continue;
    }

    $lms_id = $LMSTV->resolveLmsCustomerIdByExternalId($r['cust_external_id'], $divisionid);
    if (!$lms_id) {
        $log('Brak klienta LMS dla cust_external_id=' . $r['cust_external_id']
            . ' (SGT ' . $cust_number . ') – pomijam.');
        continue;
    }

    $log('Tworzę powiązanie klienta w LMS (' . $lms_id . ') z klientem pobranym z SGT (' . $cust_number . ').');
    // Existing SGT external id: bind LMS only (no mass custEdit). Exclusive assign clears duplicates.
    if ($LMSTV->assignTvCustNumber($lms_id, $cust_number, $divisionid)) {
        $bound_numbers[$cust_number] = true;
    } else {
        $log('Nie utworzono powiązania (LMS id=' . $lms_id . ', SGT=' . $cust_number . ').');
    }
}

if (!$incremental) {
    // Drop stale LMS bindings whose SGT numbers were not confirmed in this run
    $stale = $DB->GetAll(
        'SELECT id, tv_cust_number FROM customers WHERE tv_cust_number IS NOT NULL AND tv_cust_number <> \'\''
        . ($divisionid ? ' AND divisionid = ' . intval($divisionid) : '')
    );
    if (!empty($stale)) {
        foreach ($stale as $row) {
            if (!isset($bound_numbers[$row['tv_cust_number']])) {
                $DB->Execute('UPDATE customers SET tv_cust_number = NULL WHERE id = ?', array($row['id']));
                $log('Usunięto niepotwierdzone powiązanie LMS id=' . $row['id']
                    . ' (tv_cust_number=' . $row['tv_cust_number'] . ').');
            }
        }
    }
}
