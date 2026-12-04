<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2023 LMS Developers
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
    'test' => 't',
    'fakedate:' => 'f:',
    'start-date:' => 's:',
    'end-date:' => 'e:',
    'division:' => null,
    'customer-status:' => null,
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
tvbilling.php
(C) 2001-2023 LMS Developers

EOF;
    exit(0);
}

if (array_key_exists('help', $options)) {
    print <<<EOF
tvbilling.php
(C) 2001-2023 LMS Developers

-C, --config-file=/etc/lms/lms.ini      alternate config file (default: /etc/lms/lms.ini);
-h, --help                      print this help and exit;
-v, --version                   print version info and exit;
-q, --quiet                     suppress any output, except errors
-t, --test                      no changes are made to database;
-f, --fakedate=YYYY/MM/DD       override system date
-s, --start-date=YYYY/MM/DD     start date for invoice issued billing events
-e, --end-date=YYYY/MM/DD       end date for invoice issued billing events
    --division=<shortname>
                                limit billing event invoice issues to customers which belong to specified
                                division
    --customer-status=<status1,status2,...>
                                take assignment of customers with specified status only

EOF;
    exit(0);
}

$quiet = array_key_exists('quiet', $options);
if (!$quiet) {
    print <<<EOF
tvbilling.php
(C) 2001-2023 LMS Developers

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

define('SYS_DIR', $CONFIG['directories']['sys_dir']);
define('LIB_DIR', $CONFIG['directories']['lib_dir']);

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

require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'common.php');
require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'language.php');
require_once(LIB_DIR . DIRECTORY_SEPARATOR . 'definitions.php');

$SYSLOG = new SYSLOG($DB);

$AUTH = null;
$LMS = new LMS($DB, $AUTH, $SYSLOG);
if (isset($LANGDEFS)) {
    $LMS->ui_lang = $_ui_language;
    $LMS->lang = $_language;
}

setlocale(LC_NUMERIC, 'C');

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

$addinvoices = ConfigHelper::checkConfig('jambox.tvbilling_addinvoices');
$force_telecom_service_flag = ConfigHelper::checkValue(ConfigHelper::getConfig('invoices.force_telecom_service_flag', 'true'));
$check_customer_vat_payer_flag_for_telecom_service = ConfigHelper::checkConfig('invoices.check_customer_vat_payer_flag_for_telecom_service');

if (method_exists('Utils', 'determineAllowedCustomerStatus')) {
    $allowed_customer_status = Utils::determineAllowedCustomerStatus(
        isset($options['customer-status'])
            ? $options['customer-status']
            : ConfigHelper::getConfig('jambox.allowed_customer_status', ''),
        -1
    );

    if (empty($allowed_customer_status)) {
        $customer_status_condition = '';
    } else {
        $customer_status_condition = ' AND c.status IN (' . implode(',', $allowed_customer_status) . ')';
    }
} else {
    if (isset($options['customer-status'])) {
        die('--customer-status parameter is not supported in your LMS+ version' . PHP_EOL);
    }
    $customer_status_condition = '';
}

$fakedate = isset($options['fakedate']) ? $options['fakedate'] : null;

if (empty($fakedate)) {
    $cdate = time();
} else {
    $cdate = strtotime($fakedate);
}
list ($year, $month, $day) = explode('/', date('Y/n/j', $cdate));
$daystart = mktime(0, 0, 0, $month, $day, $year);
$dayend = mktime(23, 59, 59, $month, $day, $year);

if (array_key_exists('start-date', $options)) {
    $date = explode('/', $options['start-date']);
    $start_date = date('Y-m-d', mktime(0, 0, 0, $date[1], $date[2], $date[0]));
} else {
    $start_date = date('Y-m-d', mktime(12, 0, 0, $month - 1, 1, $year));
}

if (array_key_exists('end-date', $options)) {
    $date = explode('/', $options['end-date']);
    $end_date = date('Y-m-d', mktime(23, 59, 59, $date[1], $date[2], $date[0]));
} else {
    $end_date = date('Y-m-d');
}

//$end_date = date("Y-m-d", mktime(12, 0, 0, $month, 0, $year));
$starttime = strtotime('today', $cdate);
$endtime = strtotime('tomorrow', $cdate);
$to_insert = array();

// prepare customergroups in sql query
$customergroups = " AND EXISTS (SELECT 1 FROM customergroups g, customerassignments ca 
	WHERE c.id = ca.customerid 
		AND g.id = ca.customergroupid 
		AND (%groups)) ";
$groupnames = ConfigHelper::getConfig('jambox.tvbilling_customergroups');
$groupsql = "";
$groups = preg_split("/[[:blank:]]+/", $groupnames, -1, PREG_SPLIT_NO_EMPTY);
foreach ($groups as $group) {
    if (!empty($groupsql)) {
        $groupsql .= " OR ";
    }
    // Escape() returns a quoted literal — do not wrap again
    $groupsql .= "UPPER(g.name) = UPPER(" . $DB->Escape($group) . ")";
}
if (!empty($groupsql)) {
    $customergroups = preg_replace("/\%groups/", $groupsql, $customergroups);
}

$test = isset($options['test']);
if ($test) {
    echo "WARNING! You are using test mode." . PHP_EOL;
}

$billing_event_filter = ConfigHelper::getConfig('jambox.billing_event_filter', null, true);
$billing_event_description = ConfigHelper::getConfig('jambox.billing_event_description', '%desc');
$billing_event_msisdn_description = ConfigHelper::getConfig(
    'jambox.billing_event_msisdn_description',
    $billing_event_description
);

$res = $DB->GetAll(
    "SELECT b.* FROM tv_billingevent b
    JOIN customers c ON c.id = b.customerid
    WHERE b.tv_suspend_billing = ?
        AND (docid = 0 OR docid IS NULL)
        AND be_gross <> 0
        AND be_selling_date >= ?
        AND be_selling_date <= ?"
        . ($divisionid ? ' AND c.divisionid = ' . intval($divisionid) : '')
        . (!empty($groupnames) ? $customergroups : "")
        . $customer_status_condition . "
    ORDER BY account_id",
    array(0, $start_date, $end_date)
);

if (!empty($res)) {
    foreach ($res as $key => $r) {
        if (isset($billing_event_filter) && $billing_event_filter !== '') {
            // Config is an intentional regex; invalid pattern must not abort invoicing.
            $filter_ok = @preg_match('/^' . $billing_event_filter . '$/i', (string) $r['be_desc']);
            if ($filter_ok === false) {
                die('Invalid jambox.billing_event_filter regex' . PHP_EOL);
            } elseif (!$filter_ok) {
                continue;
            }
        }

        // Group by LMS customerid (snapshot at import) so mid-month payer changes
        // on the same SGT cust_number produce separate invoices instead of mixing A+B.
        $group_key = (int) $r['customerid'];
        if (!isset($to_insert[$group_key])) {
            $to_insert[$group_key] = array();
        }
        $to_insert[$group_key][] = $r;
    }
}
if (empty($to_insert)) {
    die($quiet ? '' : "No billing records!" . PHP_EOL);
}

$numbertemplates = array();
$numberplans = array();
$results = $DB->GetAll(
    "SELECT n.id, n.period, COALESCE(a.divisionid, 0) AS divid, isdefault
	FROM numberplans n 
	LEFT JOIN numberplanassignments a ON (a.planid = n.id) 
	WHERE doctype = ?",
    array(DOC_INVOICE)
);
if (empty($results)) {
    $results = array();
}
foreach ($results as $row) {
    if ($row['isdefault']) {
        $numberplans[$row['divid']] = $row['id'];
    }
}

$divisions = $DB->GetCol(
    'SELECT d.id
    FROM divisions d'
);
foreach ($divisions as $divisionid) {
    if (!isset($numberplans[$divisionid])) {
        $numberplans[$divisionid] = null;
    }
}

if (empty($numberplans)) {
    die($quiet ? '' : "No invoice number plans found!" . PHP_EOL);
}

$vaddresses_exists = $DB->ResourceExists('vaddresses', LMSDB::RESOURCE_TYPE_VIEW);
$pna_cityname_exists = $DB->ResourceExists('pna.cityname', LMSDB::RESOURCE_TYPE_COLUMN);
$documents_currency_exists = $DB->ResourceExists('documents.currency', LMSDB::RESOURCE_TYPE_COLUMN);

$fake_tariffid = intval(ConfigHelper::getConfig('jambox.fake_tariffid'));
if (empty($fake_tariffid)) {
    $fake_tariffid = null;
}

$telecom_services = array();

$DB->BeginTrans();

foreach ($to_insert as $key => $i) {
    $customerid = (int) $i[0]['customerid'];
    // Bill the customerid snapshotted at import time (supports mid-month transfer).
    // Do not reassign by current tv_cust_number owner — that would move historical charges.
    if ($customerid <= 0 || !$DB->GetOne('SELECT id FROM customers WHERE id = ?', array($customerid))) {
        continue;
    }

    $customer = $DB->GetRow(
        "SELECT type, lastname, name, address, city, zip, ssn, ten, countryid, divisionid, paytime, paytype, flags
        FROM customeraddressview WHERE id = ?",
        array($customerid)
    );
    if (empty($customer)) {
        continue;
    }
    $telecom_service = $force_telecom_service_flag
        && ($customer['type'] == CTYPES_PRIVATE || ($check_customer_vat_payer_flag_for_telecom_service
            && !($customer['flags'] & CUSTOMER_FLAG_VAT_PAYER)));

    if ($addinvoices) {
        $document = null;
    } else {
        $document = $DB->GetRow(
            "SELECT
                d.id,
                MAX(ic.itemid) AS itemid
            FROM documents d
            JOIN invoicecontents ic ON ic.docid = d.id
            WHERE customerid = ?
                AND sdate >= ?
                AND sdate < ?
                AND d.type = ?
                " . (defined('DOC_FLAG_NET_ACCOUNT') ? ' AND d.flags & ' . DOC_FLAG_NET_ACCOUNT . ' = 0' : '') . "
            GROUP BY d.id
            ORDER BY d.id DESC
            LIMIT 1",
            array(
                $customerid,
                $starttime,
                $endtime,
                DOC_INVOICE,
            )
        );
    }
    if (empty($document)) {
        if ($customer['paytime'] != -1) {
            $paytime = $customer['paytime'];
        } elseif (($paytime = $DB->GetOne(
            "SELECT inv_paytime FROM " . ($vaddresses_exists ? 'v' : '') . "divisions WHERE id = ?",
            array($customer['divisionid'])
        )) === null) {
            $paytime = ConfigHelper::getConfig('invoices.paytime');
        }

        if ($customer['paytype']) {
            $paytype = $customer['paytype'];
        } else {
            $paytype = $DB->GetOne(
                "SELECT inv_paytype FROM " . ($vaddresses_exists ? 'v' : '') . "divisions WHERE id = ?",
                array($customer['divisionid'])
            );
        }
        if (empty($paytype) || !isset($PAYTYPES[$paytype])) {
            $paytype = intval(ConfigHelper::getConfig('invoices.paytype'));
        }

        $numberplanid = $numberplans[$customer['divisionid']] ?? null;
        if (isset($numberplanid) && !isset($numbertemplates[$numberplanid])) {
            $numbertemplates[$numberplanid] = $DB->GetOne("SELECT template FROM numberplans WHERE id = ?", array($numberplanid));
        }

        if ($vaddresses_exists) {
            $number = $LMS->GetNewDocumentNumber(array(
                'doctype' => DOC_INVOICE,
                'planid' => $numberplanid,
                'cdate' => $cdate,
                'customerid' => $customerid,
            ));
        } else {
            $number = $LMS->GetNewDocumentNumber(DOC_INVOICE, $numberplanid, $cdate);
        }

        $args = array(
            'number' => $number,
            'cdate' => $cdate,
            'customerid' => $customerid,
        );
        if (isset($numberplanid)) {
            $args['template'] = $numbertemplates[$numberplanid];
        }
        $fullnumber = docnumber($args);

        $division = $DB->GetRow(
            "SELECT name, shortname, address, city, zip, countryid, ten, regon,
			account, inv_header, inv_footer, inv_author, inv_cplace 
			FROM " . ($vaddresses_exists ? 'v' : '') . "divisions WHERE id = ?",
            array($customer['divisionid'])
        );

        if ($documents_currency_exists) {
            $DB->Execute(
                "INSERT INTO documents (number, numberplanid, type, countryid, divisionid,
				customerid, name, address, zip, city, ten, ssn, cdate, sdate, paytime, paytype,
				div_name, div_shortname, div_address, div_city, div_zip, div_countryid, div_ten, div_regon,
				div_account, div_inv_header, div_inv_footer, div_inv_author, div_inv_cplace, fullnumber, flags,
				currency, currencyvalue)
				VALUES(?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
					?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                array($number, $numberplanid, empty($customer['countryid']) ? ($pna_cityname_exists ? null : 0) : $customer['countryid'], $customer['divisionid'],
                $customerid, $customer['lastname']." ".$customer['name'], $customer['address'], $customer['zip'],
                $customer['city'], $customer['ten'], $customer['ssn'], $cdate, $cdate, $paytime, $paytype,
                ($division['name'] ? $division['name'] : ''), ($division['shortname'] ? $division['shortname'] : ''),
                ($division['address'] ? $division['address'] : ''), ($division['city'] ? $division['city'] : ''),
                ($division['zip'] ? $division['zip'] : ''), ($division['countryid'] ? $division['countryid'] : null),
                ($division['ten'] ? $division['ten'] : ''), ($division['regon'] ? $division['regon'] : ''),
                ($division['account'] ? $division['account'] : ''), ($division['inv_header'] ? $division['inv_header'] : ''),
                ($division['inv_footer'] ? $division['inv_footer'] : ''), ($division['inv_author'] ? $division['inv_author'] : ''),
                ($division['inv_cplace'] ? $division['inv_cplace'] : ''),
                $fullnumber,
                ($telecom_service ? DOC_FLAG_TELECOM_SERVICE : 0)
                    + ($customer['flags'] & CUSTOMER_FLAG_RELATED_ENTITY && $customer['type'] == CTYPES_COMPANY ? DOC_FLAG_RELATED_ENTITY : 0),
                'PLN',
                1.00)
            );
        } else {
            $DB->Execute(
                "INSERT INTO documents (number, numberplanid, type, countryid, divisionid,
				customerid, name, address, zip, city, ten, ssn, cdate, sdate, paytime, paytype,
				div_name, div_shortname, div_address, div_city, div_zip, div_countryid, div_ten, div_regon,
				div_account, div_inv_header, div_inv_footer, div_inv_author, div_inv_cplace, fullnumber, flags)
				VALUES(?, ?, 1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
					?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                array(
                    $number, $numberplanid, empty($customer['countryid']) ? ($pna_cityname_exists ? null : 0) : $customer['countryid'], $customer['divisionid'],
                    $customerid, $customer['lastname']." ".$customer['name'], $customer['address'], $customer['zip'],
                    $customer['city'], $customer['ten'], $customer['ssn'], $cdate, $cdate, $paytime, $paytype,
                    ($division['name'] ? $division['name'] : ''), ($division['shortname'] ? $division['shortname'] : ''),
                    ($division['address'] ? $division['address'] : ''), ($division['city'] ? $division['city'] : ''),
                    ($division['zip'] ? $division['zip'] : ''), ($division['countryid'] ? $division['countryid'] : 0),
                    ($division['ten'] ? $division['ten'] : ''), ($division['regon'] ? $division['regon'] : ''),
                    ($division['account'] ? $division['account'] : ''), ($division['inv_header'] ? $division['inv_header'] : ''),
                    ($division['inv_footer'] ? $division['inv_footer'] : ''), ($division['inv_author'] ? $division['inv_author'] : ''),
                    ($division['inv_cplace'] ? $division['inv_cplace'] : ''),
                    $fullnumber,
                    ($telecom_service ? DOC_FLAG_TELECOM_SERVICE : 0)
                        + ($customer['flags'] & CUSTOMER_FLAG_RELATED_ENTITY && $customer['type'] == CTYPES_COMPANY ? DOC_FLAG_RELATED_ENTITY : 0),
                )
            );
        }
        $docid = $DB->GetLastInsertID('documents');
        $itemid = 0;
        $time = $cdate;
        $netaccount = false;
    } else {
        $docid = $document['id'];
        $itemid = $document['itemid'];
        $doc = $DB->GetRow("SELECT cdate, fullnumber, flags FROM documents WHERE id = ?", array($docid));
        $time = $doc['cdate'];
        $fullnumber = $doc['fullnumber'];
        $netaccount = defined('DOC_FLAG_NET_ACCOUNT') ? ($doc['flags'] & DOC_FLAG_NET_ACCOUNT) > 0 : false;
    }

    foreach ($i as $idx => $item) {
        // API may return VAT as fraction (0.23) or percent (23)
        $vat = (float) $item['be_vat'];
        $taxval = ($vat > 0 && $vat <= 1) ? $vat * 100 : $vat;
        $vat_fraction = $taxval / 100;
        $taxid = $DB->GetOne(
            "SELECT id
            FROM taxes
            WHERE value = ?
                AND validfrom <= ?
                AND (validto = 0 OR validto >= ?)",
            array($taxval, $cdate, $cdate)
        );
        if (empty($taxid)) {
            $DB->RollbackTrans();
            die("Fatal error: tax rate with value of '" . $taxval . "' is not defined in database!" . PHP_EOL);
        }

        $itemid++;
        $be_gross = $item['be_gross'];

        $msisdn = isset($item['msisdn']) ? (string) $item['msisdn'] : '';
        $description = strtr(
            strlen($msisdn) ? $billing_event_msisdn_description : $billing_event_description,
            array(
                '%desc' => $item['be_desc'],
                '%msisdn' => $msisdn,
                '%account_id' => $item['account_id'],
                '%cust_number' => $item['cust_number'],
                '%selling_date' => $item['be_selling_date'],
                '%package_id' => $item['package_id'],
                '%event_id' => $item['beid'],
            )
        );

        $DB->Execute(
            "INSERT INTO invoicecontents (docid, value, taxid, prodid,
			content, count, description, itemid, tariffid)
			VALUES (?, ?, ?, '', 'usl.', 1, ?, ?, ?)",
            array($docid, $netaccount ? round($item['be_gross'] / (1 + $vat_fraction), 2) : $item['be_gross'], $taxid, $description, $itemid, $fake_tariffid)
        );

        $value =  $item['be_gross'] * -1;
        if ($documents_currency_exists) {
            $DB->Execute(
                "INSERT INTO cash (time, value, taxid, customerid, comment, docid, itemid, currency, currencyvalue)
				VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
                array($time, $value, $taxid, $customerid, $description, $docid, $itemid, 'PLN', 1.00)
            );
        } else {
            $DB->Execute(
                "INSERT INTO cash (time, value, taxid, customerid, comment, docid, itemid)
				VALUES (?, ?, ?, ?, ?, ?, ?)",
                array($time, $value, $taxid, $customerid, $description, $docid, $itemid)
            );
        }
        if (!$quiet) {
            echo 'CID:' . $customerid
                . "\tDOCNUMBER:" . $fullnumber
                . "\tVAL:" . $item['be_gross'] . ($documents_currency_exists ? ' PLN' : '')
                . "\tDESC:" . $description . PHP_EOL;
        }

        $DB->Execute("UPDATE tv_billingevent SET docid = ? WHERE id = ?", array($docid, $item['id']));

        if ($telecom_service && !isset($telecom_services[$docid])) {
            $DB->Execute(
                "UPDATE documents SET flags = flags | ? WHERE id = ?",
                array(DOC_FLAG_TELECOM_SERVICE, $docid)
            );
            $telecom_services[$docid] = true;
        }
    }
}

if ($test) {
    $DB->RollbackTrans();
} else {
    $DB->CommitTrans();
}
