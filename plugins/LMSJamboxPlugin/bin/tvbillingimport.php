<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2022 LMS Developers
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
    'start-date:' => 's:',
    'end-date:' => 'e:',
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
tvbillingimport.php
(C) 2001-2022 LMS Developers

EOF;
    exit(0);
}

if (array_key_exists('help', $options)) {
    print <<<EOF
tvbillingimport.php
(C) 2001-2022 LMS Developers

-C, --config-file=/etc/lms/lms.ini      alternate config file (default: /etc/lms/lms.ini);
-h, --help                      print this help and exit;
-v, --version                   print version info and exit;
-q, --quiet                     suppress any output, except errors
-s, --start-date=YYYY/MM/DD     start date for imported billing events
-e, --end-date=YYYY/MM/DD       end date for imported billing events
    --division=<shortname>
                                limit billing imports to customers which belong to specified
                                division

EOF;
    exit(0);
}

$quiet = array_key_exists('quiet', $options);
if (!$quiet) {
    print <<<EOF
tvbillingimport.php
(C) 2001-2022 LMS Developers

EOF;
}

if (array_key_exists('config-file', $options)) {
    $CONFIG_FILE = $options['config-file'];
} else {
    $CONFIG_FILE = DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'lms' . DIRECTORY_SEPARATOR . 'lms.ini';
}

if (!$quiet) {
    echo "Using file ".$CONFIG_FILE." as config." . PHP_EOL;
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

if (array_key_exists('start-date', $options)) {
    $date = explode('/', $options['start-date']);
    $start_date = mktime(0, 0, 0, $date[1], $date[2], $date[0]);
} else {
    $start_date = mktime(0, 0, 0, intval(date('m')) - 1, 1, date('Y'));
}

if (array_key_exists('end-date', $options)) {
    $date = explode('/', $options['end-date']);
    $end_date = mktime(23, 59, 59, $date[1], $date[2], $date[0]);
} else {
    $end_date = time();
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

$suspended_customers = $DB->GetAllByKey(
    'SELECT id, tv_suspend_billing FROM customers
    WHERE tv_suspend_billing <> 0'
    . ($divisionid ? ' AND divisionid = ' . $divisionid : ''),
    'id'
);

$res = $LMSTV->GetBillingEvents(date('Y-m-d', $start_date), date('Y-m-d', $end_date));

if (!empty($res)) {
    foreach ($res as $key => $r) {
        try {
            if ($DB->GetOne('SELECT beid FROM tv_billingevent WHERE beid = ?', array($r['id']))) {
                continue;
            }

            // Resolve LMS customer: numeric/extid external id, then fallback by tv_cust_number
            $custid = 0;
            if (!empty($r['cust_external_id'])) {
                $resolved = $LMSTV->resolveLmsCustomerIdByExternalId($r['cust_external_id'], $divisionid);
                if ($resolved) {
                    $custid = $resolved;
                }
            }
            if (!$custid && !empty($r['cust_number'])) {
                $by_number = $DB->GetOne(
                    'SELECT id FROM customers WHERE tv_cust_number = ?'
                    . ($divisionid ? ' AND divisionid = ' . intval($divisionid) : '')
                    . ' ORDER BY id ASC LIMIT 1',
                    array($r['cust_number'])
                );
                if ($by_number) {
                    $custid = (int) $by_number;
                }
            }

            if ($custid && $divisionid && $LMSTV->GetCustomerDivision($custid) != $divisionid) {
                continue;
            }

            $DB->Execute(
                'INSERT INTO tv_billingevent (customerid, account_id, be_selling_date, be_desc, be_vat, be_gross, be_b2b_netto,
					group_id, cust_number, package_id, tv_suspend_billing, hash, beid)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                array(
                    $custid,
                    $r['account_id'],
                    $r['be_selling_date'],
                    $r['be_desc'],
                    empty($r['be_vat']) ? 0 : $r['be_vat'],
                    $r['be_gross'],
                    $r['be_b2b_netto'],
                    empty($r['group_id']) ? 0 : $r['group_id'],
                    $r['cust_number'],
                    $r['package_id'],
                    $custid && isset($suspended_customers[$custid]) ? $suspended_customers[$custid]['tv_suspend_billing'] : 0,
                    md5($r['id']),
                    $r['id'],
                )
            );
        } catch (Exception $e) {
            print_r($e);
        }
    }
}
