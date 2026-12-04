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

$suspended_customers = $DB->GetAllByKey(
    'SELECT id, tv_suspend_billing FROM customers
    WHERE tv_suspend_billing <> 0'
    . ($divisionid ? ' AND divisionid = ' . intval($divisionid) : ''),
    'id'
);

$msisdn_lookup = ConfigHelper::checkConfig('jambox.billing_event_msisdn_lookup');
$msisdn_by_cust_number = array();
$msisdn_column_exists = $DB->ResourceExists('tv_billingevent.msisdn', LMSDB::RESOURCE_TYPE_COLUMN);

/**
 * Resolve MVNO phone for a billing event via custGetSubscriptions (lms-plus feature).
 */
function getBillingEventMsisdn($LMSTV, &$msisdn_by_cust_number, $event)
{
    $cust_number = $event['cust_number'];

    if (!isset($msisdn_by_cust_number[$cust_number])) {
        $msisdns = array();
        try {
            $accounts = $LMSTV->get('custGetSubscriptions', array((string) $cust_number));
        } catch (Exception $e) {
            $accounts = array();
        }
        if (is_array($accounts)) {
            foreach ($accounts as $account) {
                if (empty($account['subscriptions']) || !is_array($account['subscriptions'])) {
                    continue;
                }
                foreach ($account['subscriptions'] as $subscription) {
                    if (!empty($subscription['msisdn'])) {
                        $msisdns[$account['account_id']][$subscription['package_id']][$subscription['msisdn']] = true;
                    }
                }
            }
        }
        $msisdn_by_cust_number[$cust_number] = $msisdns;
    }

    if (!isset($msisdn_by_cust_number[$cust_number][$event['account_id']])) {
        return null;
    }
    $account_msisdns = $msisdn_by_cust_number[$cust_number][$event['account_id']];

    if (isset($account_msisdns[$event['package_id']])) {
        $candidates = $account_msisdns[$event['package_id']];
    } else {
        $candidates = array();
        foreach ($account_msisdns as $package_msisdns) {
            $candidates += $package_msisdns;
        }
    }

    return count($candidates) == 1 ? (string) key($candidates) : null;
}

/**
 * Flatten billingEventsGet payload into a list of event structs.
 * Handles: list of events, single event, map keyed by SGT beid, accidental nesting.
 */
$normalizeBillingEvents = function ($res) {
    if (empty($res) || !is_array($res)) {
        return array();
    }

    // Single event struct
    if (isset($res['be_selling_date']) || isset($res['be_desc']) || isset($res['be_gross'])
        || isset($res['account_id']) || isset($res['cust_number'])) {
        return array($res);
    }

    $events = array();
    foreach ($res as $key => $item) {
        if (!is_array($item)) {
            continue;
        }

        // Nested list under an unexpected wrapper
        $looks_like_event = isset($item['be_selling_date']) || isset($item['be_desc'])
            || isset($item['be_gross']) || isset($item['account_id'])
            || isset($item['id']) || isset($item['beid']) || isset($item['cust_number']);
        if (!$looks_like_event) {
            foreach ($item as $sub) {
                if (is_array($sub)) {
                    $events[] = $sub;
                }
            }
            continue;
        }

        // Map keyed by SGT id without id field inside the struct
        if (!isset($item['id']) && !isset($item['beid'])
            && preg_match('/^[1-9][0-9]{4,}$/', (string) $key)) {
            $item['id'] = $key;
        }

        $events[] = $item;
    }

    return $events;
};

$log = function ($message) use ($quiet) {
    if (!$quiet) {
        echo $message . PHP_EOL;
    }
};

$range_start = date('Y-m-d', $start_date);
$range_end = date('Y-m-d', $end_date);
$log('Pobieram zdarzenia billingowe SGT za okres ' . $range_start . ' .. ' . $range_end . '.');

try {
    $res = $LMSTV->GetBillingEvents($range_start, $range_end);
} catch (Exception $e) {
    fwrite(STDERR, 'Błąd API billingEventsGet: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

$events = $normalizeBillingEvents($res);
$stats = array(
    'fetched' => count($events),
    'inserted' => 0,
    'skipped_existing' => 0,
    'skipped_invalid' => 0,
    'skipped_division' => 0,
    'skipped_unresolved' => 0,
    'errors' => 0,
);

$log('Odebrano zdarzeń z SGT: ' . $stats['fetched'] . '.');

if (!empty($events)) {
    foreach ($events as $r) {
        try {
            $beid = null;
            if (isset($r['id']) && $r['id'] !== '' && $r['id'] !== null) {
                $beid = $r['id'];
            } elseif (isset($r['beid']) && $r['beid'] !== '' && $r['beid'] !== null) {
                $beid = $r['beid'];
            }

            if ($beid === null || $beid === '' || !preg_match('/^[0-9]+$/', (string) $beid)) {
                $stats['skipped_invalid']++;
                fwrite(
                    STDERR,
                    'Pominięto zdarzenie bez prawidłowego id/beid'
                    . ' (cust_number=' . (isset($r['cust_number']) ? $r['cust_number'] : '?')
                    . ', selling_date=' . (isset($r['be_selling_date']) ? $r['be_selling_date'] : '?')
                    . ', gross=' . (isset($r['be_gross']) ? $r['be_gross'] : '?') . ').' . PHP_EOL
                );
                continue;
            }
            $beid = (string) $beid;

            $existing = $DB->GetRow(
                'SELECT id, docid' . ($msisdn_column_exists ? ', msisdn' : '') . ' FROM tv_billingevent WHERE beid = ?',
                array($beid)
            );
            if ($existing) {
                if ($msisdn_lookup && $msisdn_column_exists
                    && empty($existing['docid']) && !isset($existing['msisdn'])
                ) {
                    $msisdn = getBillingEventMsisdn($LMSTV, $msisdn_by_cust_number, $r);
                    if (isset($msisdn)) {
                        $DB->Execute(
                            'UPDATE tv_billingevent SET msisdn = ? WHERE id = ?',
                            array($msisdn, $existing['id'])
                        );
                    }
                }
                $stats['skipped_existing']++;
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

            if (!$custid) {
                $stats['skipped_unresolved']++;
                fwrite(STDERR, 'Pominięto zdarzenie beid=' . $beid . ' — nie znaleziono klienta LMS dla cust_number=' . ($r['cust_number'] ?? '?') . '.' . PHP_EOL);
                continue;
            }

            if ($divisionid && $LMSTV->GetCustomerDivision($custid) != $divisionid) {
                $stats['skipped_division']++;
                continue;
            }

            if (!isset($r['account_id']) || $r['account_id'] === '' || $r['account_id'] === null) {
                $stats['skipped_invalid']++;
                fwrite(STDERR, 'Pominięto zdarzenie beid=' . $beid . ' — brak account_id.' . PHP_EOL);
                continue;
            }
            if (!isset($r['be_selling_date']) || $r['be_selling_date'] === '') {
                $stats['skipped_invalid']++;
                fwrite(STDERR, 'Pominięto zdarzenie beid=' . $beid . ' — brak be_selling_date.' . PHP_EOL);
                continue;
            }
            if (!isset($r['cust_number']) || $r['cust_number'] === '') {
                $stats['skipped_invalid']++;
                fwrite(STDERR, 'Pominięto zdarzenie beid=' . $beid . ' — brak cust_number.' . PHP_EOL);
                continue;
            }

            // Clear previous DB errors so we can detect this INSERT failure.
            // Ignore DEBUG: NOERROR entries that appear when DB debug details are enabled.
            $DB->SetErrors(array());

            $package_id = 0;
            if (isset($r['package_id']) && $r['package_id'] !== '' && $r['package_id'] !== null) {
                $package_id = $r['package_id'];
            }

            $insert_cols = 'customerid, account_id, be_selling_date, be_desc, be_vat, be_gross, be_b2b_netto,
					group_id, cust_number, package_id, tv_suspend_billing, hash, beid';
            $insert_vals = '?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?';
            $insert_args = array(
                $custid,
                $r['account_id'],
                $r['be_selling_date'],
                isset($r['be_desc']) ? $r['be_desc'] : '',
                !isset($r['be_vat']) || $r['be_vat'] === '' || $r['be_vat'] === null ? 0 : $r['be_vat'],
                isset($r['be_gross']) && $r['be_gross'] !== '' && $r['be_gross'] !== null ? $r['be_gross'] : 0,
                array_key_exists('be_b2b_netto', $r) ? $r['be_b2b_netto'] : null,
                empty($r['group_id']) ? 0 : $r['group_id'],
                $r['cust_number'],
                $package_id,
                $custid && isset($suspended_customers[$custid]) ? $suspended_customers[$custid]['tv_suspend_billing'] : 0,
                md5($beid),
                $beid,
            );
            if ($msisdn_column_exists) {
                $insert_cols .= ', msisdn';
                $insert_vals .= ', ?';
                $insert_args[] = $msisdn_lookup
                    ? getBillingEventMsisdn($LMSTV, $msisdn_by_cust_number, $r)
                    : null;
            }

            $affected = $DB->Execute(
                'INSERT INTO tv_billingevent (' . $insert_cols . ')
				VALUES (' . $insert_vals . ')',
                $insert_args
            );

            $db_errors = array_values(array_filter(
                $DB->GetErrors(),
                function ($err) {
                    return !isset($err['error']) || strpos($err['error'], 'DEBUG:') !== 0;
                }
            ));

            // Success = driver reported at least one affected row and no real SQL error
            if (!($affected > 0) || !empty($db_errors)) {
                $stats['errors']++;
                $err_msg = !empty($db_errors) ? $db_errors[count($db_errors) - 1]['error'] : 'unknown DB error / 0 rows';
                fwrite(
                    STDERR,
                    'Błąd zapisu beid=' . $beid
                    . ' (cust_number=' . $r['cust_number']
                    . ', selling_date=' . $r['be_selling_date']
                    . ', gross=' . (isset($r['be_gross']) ? $r['be_gross'] : '?')
                    . '): ' . $err_msg . PHP_EOL
                );
                continue;
            }

            $stats['inserted']++;
        } catch (Exception $e) {
            $stats['errors']++;
            fwrite(STDERR, 'Wyjątek przy imporcie zdarzenia: ' . $e->getMessage() . PHP_EOL);
        }
    }
}

$log(
    'Import zakończony: fetched=' . $stats['fetched']
    . ', inserted=' . $stats['inserted']
    . ', skipped_existing=' . $stats['skipped_existing']
    . ', skipped_invalid=' . $stats['skipped_invalid']
    . ', skipped_division=' . $stats['skipped_division']
    . ', skipped_unresolved=' . $stats['skipped_unresolved']
    . ', errors=' . $stats['errors'] . '.'
);

// Non-zero only when something failed to write. Partial success still exits 0 so cron
// does not treat an otherwise useful import as hard failure; errors were printed to STDERR.
if ($stats['errors'] > 0 && $stats['inserted'] === 0) {
    exit(2);
}
if ($stats['errors'] > 0) {
    exit(3);
}
