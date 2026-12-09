<?php

/*
 * Aplikacja IPTV versja 1.2
 * 2011 ITMSOFT
 * 1.2.1 23/08/2011 19:00:00

 *  Modyfikacja: Aplikacja IPTV versja 1.2
 *  2014 SGT
 *  1.2.1 23/08/2011 19:00:00
*/

use GuzzleHttp\Client as GuzzleHttpClient;
use GuzzleHttp\Pool as GuzzleHttpPool;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Request as GuzzleHttpRequest;
use Laminas\XmlRpc\Client as XmlRpcClient;
use Laminas\XmlRpc\Request as XmlRpcRequest;
use Laminas\XmlRpc\Response as XmlRpcResponse;

class send
{
    private $h = null;
    private $http = null;
    private $auth_data = null;
    private $server = null;
    private $timeout = 10;

    public static function getInstance()
    {
        static $instance;
        if (!isset($instance)) {
            $c = __CLASS__;
            $instance = new $c;

            try {
                $instance->server = ConfigHelper::getConfig('jambox.server', 'https://sms.sgtsa.pl/sms/xmlrpc');
                $instance->timeout = intval(ConfigHelper::getConfig('jambox.http_timeout', 10));
                $instance->h = $instance->createClient($instance->timeout);
                $password = ConfigHelper::getConfig('jambox.password');
                if (!preg_match('/^[0-9a-f]{32}$/', $password)) {
                    $password = md5($password);
                }
                $instance->auth_data = array(
                    'user_name' => ConfigHelper::getConfig('jambox.username'),
                    'user_pass' => $password,
                );
            } catch (Exception $e) {
                throw new Exception('Jambox API connection failed: ' . $e->getMessage(), (int) $e->getCode(), $e);
            }
        }
        return $instance;
    }

    private function createClient($timeout)
    {
        $httpFactory = new HttpFactory();
        $this->http = new GuzzleHttpClient(array(
            'timeout' => (int) $timeout,
            'http_errors' => false,
        ));
        $httpClient = new JamboxXmlRpcHttpClient($this->http, 'LMS SGT');

        $client = new XmlRpcClient($this->server, $httpClient, $httpFactory, $httpFactory);
        // SGT API does not need system.* introspection; avoid an extra round-trip per call.
        $client->setSkipSystemLookup(true);

        return $client;
    }

    public function setTimeout($timeout)
    {
        $this->timeout = (int) $timeout;
        $this->h = $this->createClient($this->timeout);
    }

    public function get($name, $params = array())
    {
        if (!$this->h) {
            throw new Exception('Jambox API client is not initialized');
        }
        array_unshift($params, $this->auth_data);
        try {
            return $this->h->call($name, $params);
        } catch (Exception $e) {
            throw new Exception($e->getMessage(), (int) $e->getCode(), $e);
        }
    }

    /**
     * Run many XML-RPC calls at once. Keys of $calls are preserved.
     * Each call is array(method, params). Failures are not thrown.
     *
     * @return array<int|string, array{ok: bool, value: mixed}>
     */
    public function getMany(array $calls, $concurrency = 8)
    {
        $results = array();
        foreach ($calls as $key => $call) {
            $results[$key] = array('ok' => false, 'value' => null);
        }
        if (!$calls || !$this->http) {
            return $results;
        }

        $requests = function () use ($calls) {
            foreach ($calls as $key => $call) {
                $params = isset($call[1]) && is_array($call[1]) ? $call[1] : array();
                array_unshift($params, $this->auth_data);
                $xml = (string) new XmlRpcRequest($call[0], $params);
                yield $key => new GuzzleHttpRequest(
                    'POST',
                    $this->server,
                    array(
                        'Content-Type' => 'text/xml; charset=utf-8',
                        'Accept' => 'text/xml',
                        'User-Agent' => 'LMS SGT',
                    ),
                    $xml
                );
            }
        };

        $pool = new GuzzleHttpPool($this->http, $requests(), array(
            'concurrency' => max(1, (int) $concurrency),
            'fulfilled' => function ($response, $key) use (&$results) {
                try {
                    $status = $response->getStatusCode();
                    if ($status < 200 || $status >= 300) {
                        return;
                    }
                    $parsed = new XmlRpcResponse();
                    $parsed->loadXml(trim((string) $response->getBody()));
                    if ($parsed->isFault()) {
                        return;
                    }
                    $results[$key] = array('ok' => true, 'value' => $parsed->getReturnValue());
                } catch (Exception $e) {
                }
            },
        ));
        $pool->promise()->wait();

        return $results;
    }

    public function dump_backtrace()
    {
        $t = debug_backtrace();
        $tmp = '';
        unset($t[0]);
        $t = array_reverse($t);
        foreach ($t as $k => $v) {
            $args = isset($v['args']) && is_array($v['args']) ? $v['args'] : array();
            $args = array_map(function ($arg) {
                if (is_scalar($arg) || $arg === null) {
                    return (string) $arg;
                }
                return is_object($arg) ? get_class($arg) : gettype($arg);
            }, $args);
            $tmp .= $v['function'] . '(' . implode(',', $args) . ') >> ';
        }
        return $tmp;
    }

    public function getHandle()
    {
        return $this->h;
    }
}

class LMSTV extends LMS
{
    private $s = null;
    private $tv_cache = null;
    private $division_id = null;
    public $smsurl = null;

    public function __construct($DB, $AUTH, $SYSLOG)
    {
        if (!isset($_SERVER['SHELL'])) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                session_start();
            }
        } elseif (!isset($_SESSION) || !is_array($_SESSION)) {
            // CLI has no PHP session — keep a request-local array for cache flags
            $_SESSION = array();
        }
        parent::__construct($DB, $AUTH, $SYSLOG);
        $this->s = send::getInstance();
        $this->smsurl = substr(ConfigHelper::getConfig('jambox.server', 'https://sms.sgtsa.pl/sms/xmlrpc'), 0, -6);
        $this->tv_cache = new JamboxFileCache(
            PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSJamboxPlugin::PLUGIN_DIRECTORY_NAME . DIRECTORY_SEPARATOR . 'tmp',
            intval(ConfigHelper::getConfig('jambox.cache_lifetime', 472000))
        );
        $_SESSION['tv_cache'] = ConfigHelper::checkValue(ConfigHelper::getConfig('jambox.cache', '1'));
        $this->s->setTimeout(intval(ConfigHelper::getConfig('jambox.http_timeout', 10)));
    }
    public function cleanCache()
    {
        $this->tv_cache->clean(JamboxFileCache::CLEANING_MODE_ALL);
    }


    /**
     * Load from TV file cache. Distinguishes miss (false from cache) from cached empty array.
     * @return array{0: bool, 1: mixed} [hit, data]
     */
    private function tvCacheLoad($cache_name)
    {
        if (empty($_SESSION['tv_cache'])) {
            return array(false, null);
        }
        $data = $this->tv_cache->load($cache_name);
        if ($data === false) {
            return array(false, null);
        }
        return array(true, $data);
    }

    public function tvCacheName($function, $suffix)
    {
        return $function . ($this->division_id ? '_' . $this->division_id : '') . '_' . $suffix;
    }

    /**
     * Resolve many cached XML-RPC reads in one parallel round.
     * A job is array(cache, method, params, tags). Failures become an empty array and are not cached.
     */
    public function fetchManyCached(array $jobs, $concurrency = 8)
    {
        $out = array();
        $pending = array();
        foreach ($jobs as $key => $job) {
            list($hit, $data) = $this->tvCacheLoad($job['cache']);
            if ($hit && is_array($data)) {
                $out[$key] = $data;
                continue;
            }
            $pending[$key] = $job;
        }
        if (!$pending) {
            return $out;
        }

        $calls = array();
        foreach ($pending as $key => $job) {
            $calls[$key] = array($job['method'], $job['params']);
        }
        $batch = $this->s->getMany($calls, $concurrency);
        foreach ($pending as $key => $job) {
            $item = isset($batch[$key]) ? $batch[$key] : array('ok' => false);
            if (empty($item['ok']) || !is_array($item['value'])) {
                $out[$key] = array();
                continue;
            }
            $out[$key] = $item['value'];
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->save($item['value'], $job['cache'], $job['tags']);
            }
        }

        return $out;
    }


    public function setDivision($division_id)
    {
        $this->division_id = $division_id;
    }

    public function get($name, $params = array())
    {
        return $this->s->get($name, $params);
    }
    public function GetBillingEvents($start_date = '', $end_date = '', $id = '')
    {
        $start_date = str_replace("/", "-", $start_date);
        $end_date = str_replace("/", "-", $end_date);
        $this->s->setTimeout(intval(ConfigHelper::getConfig('jambox.long_timeout', 30)));
        return $this->s->get('billingEventsGet', array($start_date, $end_date, $id));
    }
    public function GetBillingEventsDB($start_date = '', $end_date = '', $id = '', $docid = null, $orderby = 'beid', $direction = 'asc')
    {
        $allowed_order = array(
            'beid', 'id', 'customerid', 'account_id', 'be_selling_date', 'be_desc',
            'be_vat', 'be_gross', 'group_id', 'cust_number', 'package_id', 'docid',
        );
        if (!in_array($orderby, $allowed_order, true)) {
            $orderby = 'beid';
        }
        $direction = strtolower((string) $direction) === 'desc' ? 'DESC' : 'ASC';

        $where = array('id > 0');
        $args = array();
        if ($id !== '' && $id !== null && $id !== false && $id !== '0') {
            $where[] = 'group_id = ?';
            $args[] = (int) $id;
        }
        if ($start_date) {
            $where[] = 'be_selling_date >= ?';
            $args[] = str_replace('/', '-', $start_date);
        }
        if ($end_date) {
            $where[] = 'be_selling_date <= ?';
            $args[] = str_replace('/', '-', $end_date);
        }
        if ($docid) {
            $where[] = 'docid = ?';
            $args[] = (int) $docid;
        }

        return $this->DB->GetAll(
            'SELECT * FROM tv_billingevent WHERE ' . implode(' AND ', $where)
            . ' ORDER BY ' . $orderby . ' ' . $direction,
            $args
        );
    }
    /**
     * Whether a TV customer number is present (do not use (int) cast — numbers may be non-numeric).
     */
    public function isTvCustNumberSet($cust_number)
    {
        return $cust_number !== null && $cust_number !== false && $cust_number !== '';
    }

    /**
     * Resolve LMS customer id from SGT cust_external_id (numeric id, customerextids, or legacy extid).
     */
    public function resolveLmsCustomerIdByExternalId($cust_external_id, $divisionid = null)
    {
        if ($cust_external_id === null || $cust_external_id === false || $cust_external_id === '') {
            return null;
        }

        $cust_external_id = (string) $cust_external_id;

        if (preg_match('/^[0-9]+$/', $cust_external_id)) {
            $sql = 'SELECT id FROM customers WHERE id = ?';
            $args = array($cust_external_id);
            if ($divisionid) {
                $sql .= ' AND divisionid = ?';
                $args[] = (int) $divisionid;
            }
            $id = $this->DB->GetOne($sql, $args);
            return $id ? (int) $id : null;
        }

        if ($this->DB->ResourceExists('customerextids', LMSDB::RESOURCE_TYPE_TABLE)) {
            $sql = 'SELECT c.id FROM customers c
                JOIN customerextids ce ON ce.customerid = c.id
                WHERE ce.extid = ?';
            $args = array($cust_external_id);
            if ($divisionid) {
                $sql .= ' AND c.divisionid = ?';
                $args[] = (int) $divisionid;
            }
            $sql .= ' ORDER BY c.id ASC LIMIT 1';
            $id = $this->DB->GetOne($sql, $args);
            return $id ? (int) $id : null;
        }

        if ($this->DB->ResourceExists('customers.extid', LMSDB::RESOURCE_TYPE_COLUMN)) {
            $sql = 'SELECT id FROM customers WHERE extid = ?';
            $args = array($cust_external_id);
            if ($divisionid) {
                $sql .= ' AND divisionid = ?';
                $args[] = (int) $divisionid;
            }
            $sql .= ' ORDER BY id ASC LIMIT 1';
            $id = $this->DB->GetOne($sql, $args);
            return $id ? (int) $id : null;
        }

        return null;
    }

    /**
     * Compare SGT cust_external_id with LMS customer id (numeric-aware, like PHP == for digit strings).
     */
    public function externalIdMatchesLmsCustomer($external_id, $customerid)
    {
        if ($external_id === null || $external_id === false || $external_id === '') {
            return false;
        }
        $external_id = (string) $external_id;
        $customerid = (string) $customerid;
        if (preg_match('/^[0-9]+$/', $external_id) && preg_match('/^[0-9]+$/', $customerid)) {
            return (int) $external_id === (int) $customerid;
        }
        return $external_id === $customerid;
    }

    /**
     * Bind LMS customer to SGT cust_number exclusively (clears the number from any other LMS customer).
     * Returns true when the target customer holds the number afterwards.
     */
    public function assignTvCustNumber($customerid, $cust_number, $divisionid = null)
    {
        $customerid = (int) $customerid;
        $cust_number = (string) $cust_number;
        if ($customerid <= 0 || !$this->isTvCustNumberSet($cust_number)) {
            return false;
        }

        // Verify target is eligible before clearing other holders (avoids wipe on division mismatch)
        $check_sql = 'SELECT id FROM customers WHERE id = ?';
        $check_args = array($customerid);
        if ($divisionid) {
            $check_sql .= ' AND divisionid = ?';
            $check_args[] = (int) $divisionid;
        }
        if (!$this->DB->GetOne($check_sql, $check_args)) {
            return false;
        }

        $this->DB->Execute(
            'UPDATE customers SET tv_cust_number = NULL WHERE tv_cust_number = ? AND id <> ?',
            array($cust_number, $customerid)
        );

        $this->DB->Execute(
            'UPDATE customers SET tv_cust_number = ? WHERE id = ?',
            array($cust_number, $customerid)
        );

        $bound = $this->DB->GetOne(
            'SELECT id FROM customers WHERE id = ? AND tv_cust_number = ?',
            array($customerid, $cust_number)
        );

        return !empty($bound);
    }

    public function CustomerExport($customerid)
    {
        $customeradd = $this->DB->GetRow('SELECT c.* FROM '
            . ($this->DB->ResourceExists('customeraddressview', LMSDB::RESOURCE_TYPE_VIEW) ? 'customeraddressview' : 'customers') .' c
			WHERE c.id = ?', array($customerid));
        if (empty($customeradd) || empty($customeradd['id'])) {
            throw new Exception('Customer not found in LMS');
        }
        $customeradd['emails'] = $this->DB->GetCol('SELECT contact FROM customercontacts
			WHERE customerid = ? AND (type & ?) > 0', array($customerid, CONTACT_EMAIL));
        if (empty($customeradd['emails'])) {
            $customeradd['emails'] = array();
        }
        $customeradd['phones'] = $this->DB->GetCol('SELECT contact FROM customercontacts
			WHERE customerid = ? AND (type & ?) > 0', array($customerid, CONTACT_MOBILE | CONTACT_LANDLINE));
        if (empty($customeradd['phones'])) {
            $customeradd['phones'] = array();
        }
        if ($this->isTvCustNumberSet($customeradd['tv_cust_number'])) {
            $mode = 'edit';
            $cust_number = $customeradd['tv_cust_number'];
        } else {
            $mode = 'add';
            $cust_number = null;
            $cust_list = $this->CustomerList();
            // null means API failure — do not create a duplicate in SGT
            if ($cust_list === null) {
                throw new Exception('Unable to fetch SGT customer list');
            }
            if (!empty($cust_list)) {
                foreach ($cust_list as $cust) {
                    if (isset($cust['cust_external_id'])
                        && $this->externalIdMatchesLmsCustomer($cust['cust_external_id'], $customerid)) {
                        $mode = 'edit';
                        $cust_number = $cust['cust_number'];
                        break;
                    }
                }
            }
        }
            // replace empty bulding and apartment numbers - replace by '.'
            $customeradd['building'] = empty($customeradd['building']) ? '.' : $customeradd['building'];
            $customeradd['apartment'] = empty($customeradd['apartment']) ? '.' : $customeradd['apartment'];
            // if post city is empty replace all post address fields by relative main address fields
        if (empty($customeradd['post_city'])) {
            $customeradd['post_city'] = $customeradd['city'];
            $customeradd['post_zip'] = $customeradd['zip'];
            $customeradd['post_street'] = $customeradd['street'];
            $customeradd['post_building'] = $customeradd['building'];
            $customeradd['post_apartment'] = $customeradd['apartment'];
        } else {
            // replace post address fields other than city by '.' if corresponding field value is empty
            $customeradd['post_zip'] = empty($customeradd['post_zip']) ? '.' : $customeradd['post_zip'];
            $customeradd['post_street'] = empty($customeradd['post_street']) ? '.' : $customeradd['post_street'];
            $customeradd['post_building'] = empty($customeradd['post_building']) ? '.' : $customeradd['post_building'];
            $customeradd['post_apartment'] = empty($customeradd['post_apartment']) ? '.' : $customeradd['post_apartment'];
        }
            $cust_data = array(
                'cust_name'         => lms_ucwords(empty($customeradd['name']) ? 'FIRMA' : $customeradd['name']),
                'cust_surname'      => lms_ucwords($customeradd['lastname']),
                'cust_pesel'        => $customeradd['ssn'],
                'cust_nip'          => $customeradd['ten'],
                'cust_m_city'       => $customeradd['city'],
                'cust_m_postal_code'    => $customeradd['zip'],
                'cust_m_street' => $customeradd['street'],
                'cust_m_home_nr'    => $customeradd['building'],
                'cust_m_flat'       => $customeradd['apartment'],
                'cust_c_city'       => $customeradd['post_city'],
                'cust_c_postal_code'    => $customeradd['post_zip'],
                'cust_c_street'     => $customeradd['post_street'],
                'cust_c_home_nr'    => $customeradd['post_building'],
                'cust_c_flat'       => $customeradd['post_apartment'],
                'cust_valid_num'    => $customeradd['icn'],
                'cust_external_id' => (string) $customeradd['id'],
                // API custAdd/custEdit: company flag
                'cust_is_company'  => (isset($customeradd['type']) && (int) $customeradd['type'] === CTYPES_COMPANY),
            );
            $cust_data['cust_email'] = empty($customeradd['emails']) ? '' : $customeradd['emails'][0];
            $cust_data['cust_phone1'] = empty($customeradd['phones']) ? '' : $this->normalizeSmsPhone($customeradd['phones'][0]);
            $cust_data['cust_phone2'] = count($customeradd['phones']) >= 2 ? $this->normalizeSmsPhone($customeradd['phones'][1]) : '';
            if ($mode == 'edit') {
                // SGT first — avoid LMS-only binding when API fails
                $this->s->get('custEdit', array($cust_number, $cust_data));
                if (!$this->assignTvCustNumber($customerid, $cust_number)) {
                    throw new Exception('Failed to bind tv_cust_number in LMS');
                }
            } else {
                $cust_data['cust_vod_pin']      = rand(1000, 9999);
                $cust_data['cust_master_pin']   = rand(1000, 9999);
                $cust_number = $this->s->get('custAdd', array($cust_data));
                if (!$this->isTvCustNumberSet($cust_number)) {
                    throw new Exception('SGT custAdd did not return cust_number');
                }
                if (!$this->assignTvCustNumber($customerid, $cust_number)) {
                    throw new Exception('Failed to bind tv_cust_number in LMS after custAdd');
                }
            }
            $this->_cleanCustomerCache($customerid);
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->clean(JamboxFileCache::CLEANING_MODE_MATCHING_ANY_TAG, array('customer'));
            }
            return $cust_number;
    }
    public function CustomerUpdateExternalID($cust_data, $divisionid = null)
    {
        $lms_id = $this->resolveLmsCustomerIdByExternalId(
            isset($cust_data['cust_external_id']) ? $cust_data['cust_external_id'] : null,
            $divisionid
        );
        if (!$lms_id || !$this->isTvCustNumberSet(isset($cust_data['cust_number']) ? $cust_data['cust_number'] : null)) {
            return false;
        }

        // Always store numeric LMS id in SGT
        $cust_data['cust_external_id'] = $lms_id;
        $this->s->get('custEdit', array($cust_data['cust_number'], $cust_data));

        if (!$this->assignTvCustNumber($lms_id, $cust_data['cust_number'], $divisionid)) {
            return false;
        }

        $this->_cleanCustomerCache($lms_id);
        if (!empty($_SESSION['tv_cache'])) {
            $this->tv_cache->clean(JamboxFileCache::CLEANING_MODE_MATCHING_ANY_TAG, array('customer'));
        }
        return true;
    }
    public function CustomerGetNumber($id)
    {
        $cust_number = $this->DB->GetOne('SELECT tv_cust_number FROM customers WHERE id = ?', array($id));
        return $this->isTvCustNumberSet($cust_number) ? $cust_number : false;
    }
    public function ExistsInLMS($customerid)
    {
        $cust_number = $this->DB->GetOne('SELECT tv_cust_number FROM customers WHERE id = ?', array($customerid));
        return $this->isTvCustNumberSet($cust_number) ? $cust_number : false;
    }
    public function GetCustomer($id, $short = false)
    {
        $data = array(
            'tv_cust_number' => $this->DB->GetOne('SELECT tv_cust_number FROM customers WHERE id = ?', array($id)),
        );
        if (!$this->isTvCustNumberSet($data['tv_cust_number'])) {
            return $data;
        }

        $res = $this->CustomerList($data['tv_cust_number']);
        if ($res === null || !is_array($res) || empty($res)) {
            return $data;
        }

        return $res[0];
    }
    private function updatePackagePrices($package_groups)
    {
        if (empty($package_groups)) {
            $this->DB->Execute('DELETE FROM tv_package_prices');
            return;
        }
        $packages_to_delete = $this->DB->GetCol('SELECT DISTINCT package_id FROM tv_package_prices');
        $packages_to_delete = empty($packages_to_delete) ? array() : array_flip($packages_to_delete);
        foreach ($package_groups as $package_group) {
            if (!isset($package_group['packages'])) {
                continue;
            }
            foreach ($package_group['packages'] as $package) {
                if (isset($packages_to_delete[$package['package_id']])) {
                    unset($packages_to_delete[$package['package_id']]);
                    $this->DB->Execute('DELETE FROM tv_package_prices WHERE package_id = ?', array($package['package_id']));
                }
                foreach ($package['package_prices'] as $package_price) {
                    $this->DB->Execute(
                        'INSERT INTO tv_package_prices (package_id, month_start, month_end,
						gross_price, netto_price, is_charged_once) VALUES (?, ?, ?, ?, ?, ?)',
                        array(
                            $package['package_id'],
                            empty($package_price['month_start']) ? null : $package_price['month_start'],
                            empty($package_price['month_end']) ? null : $package_price['month_end'],
                            $package_price['gross_price'],
                            $package_price['netto_price'],
                            $package_price['is_charged_once'],
                        )
                    );
                }
            }
        }
        if (!empty($packages_to_delete)) {
            $this->DB->Execute('DELETE FROM tv_package_prices WHERE package_id IN ?', array(array_keys($packages_to_delete)));
        }
    }
    public function PackageGetAll()
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '');
        list($cache_hit, $res) = $this->tvCacheLoad($cache_name);
        if (!$cache_hit) {
            try {
                $res = $this->s->get('packageGetAll');
            } catch (Exception $e) {
                // Do not wipe tv_package_prices or cache an empty failure payload
                return array();
            }
            if (!is_array($res)) {
                return array();
            }
            $this->updatePackagePrices($res);
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->save($res, $cache_name, array('packagelist'));
            }
        }
        return is_array($res) ? $res : array();
    }
    public function PackageGetAvail($customerid, $account_id)
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $account_id;
        list($cache_hit, $res) = $this->tvCacheLoad($cache_name);
        if (!$cache_hit) {
            try {
                $res = $this->s->get('packageGetAvail', array($account_id));
            } catch (Exception $e) {
                return [];
            }
            if (!is_array($res)) {
                $res = array();
            }
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$customerid));
            }
        }
        return is_array($res) ? $res : array();
    }
    public function AccountLock($customerid, $account_id)
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('accountLock', array((string)$account_id));
    }
    public function AccountUnlock($customerid, $account_id)
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('accountUnlock', array((string)$account_id));
    }
    public function AccountAdd($cust_number, $customerid, $acc_data)
    {
        if (!$this->isTvCustNumberSet($cust_number)) {
            $cust_number = $this->CustomerExport($customerid);
        }
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('accountAdd', array($cust_number, $acc_data));
    }
    public function AccountDel($customerid, $account_id)
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('accountDel', array($account_id));
    }
    public function AccountEdit($customerid, $account_id, $acc_data)
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('accountEdit', array($account_id, $acc_data));
    }
    public function stbGetRegistered($show_mode = '')
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $show_mode;
        list($cache_hit, $res) = $this->tvCacheLoad($cache_name);
        if (!$cache_hit) {
            try {
                $res = $this->s->get('stbGetRegistered', array($show_mode));
            } catch (Exception $e) {
                return [];
            }
            if (!is_array($res)) {
                $res = array();
            }
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->save($res, $cache_name, array('stblist'));
            }
        }
        return is_array($res) ? $res : array();
    }

    /**
     * Normalize custList payload to a list of customer structs (or null on API failure).
     */
    private function normalizeCustomerRows($res)
    {
        if ($res === null) {
            return null;
        }
        if (!is_array($res) || empty($res)) {
            return array();
        }
        // Single customer struct
        if (isset($res['cust_number']) || isset($res['cust_external_id']) || isset($res['cust_master_pin'])) {
            return array($res);
        }
        $out = array();
        foreach ($res as $item) {
            if (is_array($item) && (isset($item['cust_number']) || isset($item['cust_external_id']))) {
                $out[] = $item;
            }
        }
        return $out;
    }

    //public function CustomerList($cust_number = null){
    public function CustomerList($cust_number = '')
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $cust_number;
        $id = null;
        if ($this->isTvCustNumberSet($cust_number)) {
            $id = $this->DB->GetOne('SELECT id FROM customers WHERE tv_cust_number = ?', array($cust_number));
        }
        list($cache_hit, $res) = $this->tvCacheLoad($cache_name);
        if (!$cache_hit) {
            try {
                $res = $this->s->get('custList', array($cust_number));
            } catch (Exception $e) {
                // Do not cache failures — otherwise export/sync keep seeing a poisoned null.
                return null;
            }
            $res = $this->normalizeCustomerRows($res);
            if (!empty($_SESSION['tv_cache']) && $res !== null) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$id));
            }
        } else {
            $res = $this->normalizeCustomerRows($res);
        }
        return $res;
    }
    public function GetCustomerByCustNumber($cust_number)
    {
         return $this->DB->GetOne('SELECT id FROM customers WHERE tv_cust_number = ?', array($cust_number));
    }
    //public function MessagesList($customerid = null, $cust_number = null){
    public function MessagesList($customerid = null, $cust_number = '')
    {
        //if ($customerid) $cust_number = (string)$this->DB->GetOne('SELECT cust_number FROM customers WHERE id = ?', array($customerid));
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $customerid;
        list($cache_hit, $res) = $this->tvCacheLoad($cache_name);
        if (!$cache_hit) {
            try {
                $res = $this->s->get('meldingerList', array($cust_number));
            } catch (Exception $e) {
                return [];
            }
            if (!is_array($res)) {
                $res = array();
            }
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->save($res, $cache_name, array('customermsgs', 'customermsgs'.$customerid));
            }
        }
        return is_array($res) ? $res : array();
    }
    public function MeldingerDel($ids = null, $customerid = null, $cust_number = null)
    {
        $res = null;
        if ($customerid && ($cust_number === null || $cust_number === '')) {
            $cust_number = $this->DB->GetOne('SELECT tv_cust_number FROM customers WHERE id = ?', array((int) $customerid));
        }
        // API: meldingerDel(meldinger_ids array, cust_number string)
        // Empty array / empty string for unused optional args (see API type legend).
        if (is_array($ids) && !empty($ids)) {
            $res = $this->s->get('meldingerDel', array(array_values($ids), ''));
        } elseif ($cust_number !== null && $cust_number !== '' && $cust_number !== false) {
            $res = $this->s->get('meldingerDel', array(array(), (string) $cust_number));
        }
        if (!empty($_SESSION['tv_cache'])) {
            $this->tv_cache->clean(JamboxFileCache::CLEANING_MODE_MATCHING_ANY_TAG, array('customermsgs', 'customermsgs'.$customerid));
            $this->tv_cache->clean(JamboxFileCache::CLEANING_MODE_MATCHING_ANY_TAG, array('customermsgs'));
        }
        return $res;
    }
    /**
     * Send STB message. Form fields msg_body / msg_body_extended map to API msg_teaser / msg_body.
     */
    public function MeldingerSend($customerid, $msg_teaser, $msg_teaser_valid_from, $msg_teaser_valid_to, $msg_body, $msg_valid_from, $msg_valid_to, $msg_prio, $msg_show_priority)
    {
        $cust_number = null;
        if ($customerid) {
            $cust_number = (string)$this->DB->GetOne('SELECT tv_cust_number FROM customers WHERE id = ?', array((int)$customerid));
            if ($cust_number === '') {
                $cust_number = null;
            }
        }
        $res = $this->s->get('meldingerSend', array(
            $cust_number,
            (string) $msg_teaser,
            str_replace('/', '-', (string) $msg_teaser_valid_from),
            str_replace('/', '-', (string) $msg_teaser_valid_to),
            (string) $msg_body,
            str_replace('/', '-', (string) $msg_valid_from),
            str_replace('/', '-', (string) $msg_valid_to),
            (string) $msg_prio,
            (string) $msg_show_priority,
        ));
        if (!empty($_SESSION['tv_cache'])) {
            $this->tv_cache->clean(JamboxFileCache::CLEANING_MODE_MATCHING_ANY_TAG, array('customermsgs', 'customermsgs'.$customerid));
        }
        return $res;
    }
    public function StbUnlink($customerid, $account_id, $stb_mac)
    {
        $_SESSION['stbsearch'] = null;
        $this->_cleanCustomerCache($customerid);
        $this->_cleanSTBListCache();
        return $this->s->get('stbUnlink', array((string) $account_id, $this->normalizeSmsMac($stb_mac)));
    }
    public function StbLink($customerid, $account_id, $stb_mac, $subnet_id, $cust_order_id)
    {
        $_SESSION['stbsearch'] = null;
        $this->_cleanCustomerCache($customerid);
        $this->_cleanSTBListCache();
        // API stbLink(..., msisdn) — empty string for TV (not MVNO)
        return $this->s->get('stbLink', array(
            (string) $account_id,
            $this->normalizeSmsMac($stb_mac),
            (string) $subnet_id,
            (string) $cust_order_id,
            '',
        ));
    }
    public function StbRemove($stb_mac)
    {
        $_SESSION['stbsearch'] = null;
        $this->_cleanSTBListCache();
        return $this->s->get('stbRemove', array($this->normalizeSmsMac($stb_mac)));
    }
    public function StbRegister($stb_mac, $stb_serial, $stb_model)
    {
        $_SESSION['stbsearch'] = null;
        $this->_cleanSTBListCache();
        return $this->s->get('stbRegister', array(
            $this->normalizeSmsMac($stb_mac),
            (string) $stb_serial,
            (string) $stb_model,
        ));
    }

    public function StbChangeSubnet($customerid, $stb_mac, $subnet_id)
    {
        $_SESSION['stbsearch'] = null;

        $this->_cleanCustomerCache($customerid);
        $this->_cleanSTBListCache();

        return $this->s->get('stbChangeSubnet', array($this->normalizeSmsMac($stb_mac), (int) $subnet_id));
    }

    private function getPackagePrices(&$accounts)
    {
        if (!is_array($accounts) || empty($accounts)) {
            return;
        }
        $now = time();
        foreach ($accounts as &$account) {
            if (empty($account['subscriptions']) || !is_array($account['subscriptions'])) {
                continue;
            }
            foreach ($account['subscriptions'] as &$subscription) {
                $sub_valid_from = empty($subscription['sub_valid_from']) ? 0 : strtotime($subscription['sub_valid_from']);
                $sub_valid_to = empty($subscription['sub_valid_to']) ? 0 : strtotime($subscription['sub_valid_to']);
                if ($sub_valid_from > $now || ($sub_valid_to && $sub_valid_to <= $now)) {
                    continue;
                }
                $package_prices = $this->DB->GetAll(
                    'SELECT * FROM tv_package_prices WHERE package_id = ?',
                    array($subscription['package_id'])
                );
                if (empty($package_prices)) {
                    continue;
                }
                foreach ($package_prices as &$package_price) {
                    if ($package_price['is_charged_once']) {
                        continue;
                    }
                    $package_price_start = empty($package_price['month_start']) ? $sub_valid_from :
                        strtotime($package_price['month_start'], $sub_valid_from);
                    $package_price_end = empty($package_price['month_end']) ? $sub_valid_to :
                        strtotime($package_price['month_end'], $sub_valid_from);
                    if ($package_price_start <= $now && (!$package_price_end || $package_price_end > $now)) {
                        $subscription['price'] = $package_price['gross_price'];
                        break;
                    }
                }
                unset($package_price);
            }
            unset($subscription);
        }
        unset($account);
    }
    public function CustomerGetSubscriptions($customerid, $cust_number)
    {
        //$cust_number = $this->DB->GetOne('SELECT cust_number FROM customers WHERE id = ?', array($customerid));
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $customerid;
        list($cache_hit, $res) = $this->tvCacheLoad($cache_name);
        if (!$cache_hit) {
            try {
                $res = $this->s->get('custGetSubscriptions', array($cust_number));
            } catch (Exception $e) {
                return [];
            }
            if (!is_array($res)) {
                $res = array();
            }
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$customerid));
            }
        }
        if (!is_array($res)) {
            $res = array();
        }
        $this->getPackagePrices($res);
        return $res;
    }
    public function AccountGetSTB($customerid, $account_id)
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $account_id;
        list($cache_hit, $res) = $this->tvCacheLoad($cache_name);
        if (!$cache_hit) {
            try {
                $res = $this->s->get('accountGetSTB', array((string)$account_id));
            } catch (Exception $e) {
                return [];
            }
            if (!is_array($res)) {
                $res = array();
            }
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$customerid));
            }
        }
        return is_array($res) ? $res : array();
    }
    public function GetPackagesForUpgrade($customerid, $subscription_id)
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $subscription_id;
        list($cache_hit, $res) = $this->tvCacheLoad($cache_name);
        if (!$cache_hit) {
            try {
                $res = $this->s->get('getPackagesForUpgrade', array((string)$subscription_id));
            } catch (Exception $e) {
                return [];
            }
            if (!is_array($res)) {
                $res = array();
            }
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$customerid));
            }
        }
        return is_array($res) ? $res : array();
    }
    public function GetExtraPackagesForSubscription($customerid, $subscription_id)
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $subscription_id;
        list($cache_hit, $res) = $this->tvCacheLoad($cache_name);
        if (!$cache_hit) {
            try {
                $res = $this->s->get('getExtraPackagesForSubscription', array((string)$subscription_id));
            } catch (Exception $e) {
                return [];
            }
            if (!is_array($res)) {
                $res = array();
            }
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$customerid));
            }
        }
        return is_array($res) ? $res : array();
    }
    public function SubnetList()
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '');
        list($cache_hit, $res) = $this->tvCacheLoad($cache_name);
        if (!$cache_hit) {
            try {
                $res = $this->s->get('subnetList');
            } catch (Exception $e) {
                return [];
            }
            if (!is_array($res)) {
                $res = array();
            }
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->save($res, $cache_name, array('subnetlist'));
            }
        }
        return is_array($res) ? $res : array();
    }
    public function SubnetSplit($subnet_id, $subnet_name1 = "", $subnet_name2 = "")
    {
        if (!empty($_SESSION['tv_cache'])) {
            $this->tv_cache->clean(JamboxFileCache::CLEANING_MODE_MATCHING_ANY_TAG, array('subnetlist'));
        }
        $this->_cleanCustomerCache();
        $this->_cleanSTBListCache();
        return $this->s->get('subnetSplit', array($subnet_id, $subnet_name1, $subnet_name2));
    }

    public function PackagesValidate($account_id, $package_id)
    {
        // API requires array of package id strings
        if (!is_array($package_id)) {
            $package_id = array($package_id);
        }
        $package_id = array_map('strval', array_values($package_id));
        return $this->s->get('packagesValidate', array((string) $account_id, $package_id));
    }

    public function PackagesAdd($customerid, $account_id, $packages_id, $start_date = '')
    {
        if (!is_array($packages_id)) {
            $packages_id = array($packages_id);
        }
        $packages_id = array_map('strval', array_values($packages_id));
        $start_date = str_replace('/', '-', (string) $start_date);
        $res = $this->s->get('packagesAdd', array((string) $account_id, $packages_id, $start_date));
        $this->_cleanCustomerCache($customerid);
        return $res;
    }
    public function PackagesEntitle($customerid, $account_id, $packages_id, $start_date = '')
    {
        if (!is_array($packages_id)) {
            $packages_id = array($packages_id);
        }
        $packages_id = array_map('strval', array_values($packages_id));
        $start_date = str_replace('/', '-', (string) $start_date);
        $res = $this->s->get('packagesEntitle', array((string) $account_id, $packages_id, $start_date));
        $this->_cleanCustomerCache($customerid);
        return $res;
    }
    public function SubscriptionActivate($customerid, $account_id, $subscription_id)
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('subscriptionActivate', array((string) $account_id, (string) $subscription_id));
    }
    public function SubscriptionTerminate($customerid, $account_id, $subscription_id, $term_date, $term_fee = '', $term_desc = '')
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('subscriptionTerminate', array(
            (string) $account_id,
            (string) $subscription_id,
            str_replace('/', '-', (string) $term_date),
            (string) $term_fee,
            (string) $term_desc,
        ));
    }
    public function UpdatePin($customerid, $cust_master_pin, $cust_vod_pin)
    {
        $cust_number = null;
        $cust_master_pin = (string) $cust_master_pin;
        $cust_vod_pin = (string) $cust_vod_pin;
        // API PIN format: DDDD
        if (!preg_match('/^\d{4}$/', $cust_master_pin) || !preg_match('/^\d{4}$/', $cust_vod_pin)) {
            throw new Exception('PIN musi składać się z dokładnie 4 cyfr');
        }
        $data = $this->GetCustomer($customerid);
        if (!empty($data['cust_number'])) {
            $cust_number = $data['cust_number'];
            $cust_data = array(
                'cust_master_pin'   => $cust_master_pin,
                'cust_vod_pin'      => $cust_vod_pin,
            );
            $this->s->get('custEdit', array($cust_number, $cust_data));
            $this->_cleanCustomerCache($customerid);
            if (!empty($_SESSION['tv_cache'])) {
                $this->tv_cache->clean(JamboxFileCache::CLEANING_MODE_MATCHING_ANY_TAG, array('customer'));
            }
        }
        return $cust_number;
    }

    /**
     * Normalize phone to API format +48DDDDDDDDD when possible.
     */
    private function normalizeSmsPhone($phone)
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '') {
            return '';
        }
        if (strpos($digits, '00') === 0) {
            $digits = substr($digits, 2);
        }
        if (strpos($digits, '48') === 0 && strlen($digits) >= 11) {
            return '+' . $digits;
        }
        if (strlen($digits) === 9) {
            return '+48' . $digits;
        }
        return (string) $phone;
    }

    /**
     * Normalize MAC to API format HH:HH:HH:HH:HH:HH (uppercase hex).
     */
    private function normalizeSmsMac($mac)
    {
        $hex = strtoupper(preg_replace('/[^0-9A-Fa-f]/', '', (string) $mac));
        if (strlen($hex) !== 12) {
            return (string) $mac;
        }
        return implode(':', str_split($hex, 2));
    }
    private function _cleanCustomerCache($customerid = null)
    {
        if (!empty($_SESSION['tv_cache'])) {
            $this->tv_cache->clean(JamboxFileCache::CLEANING_MODE_MATCHING_ANY_TAG, array('customer'.$customerid));
        }
    }
    private function _cleanSTBListCache()
    {
        if (!empty($_SESSION['tv_cache'])) {
            $this->tv_cache->clean(JamboxFileCache::CLEANING_MODE_MATCHING_ANY_TAG, array('stblist'));
        }
    }

    /* Funkcja ustawia bilans operatora w tvPanelu */
    public function setCustomerPaymentInfo()
    {
        $upload_date = Date("Y-m-d");
        $tv_cust_list = $this->CustomerList();
        $payment_info_array = array();
        if (!empty($tv_cust_list) && is_array($tv_cust_list)) {
            foreach ($tv_cust_list as $list) {
                if (!is_array($list) || empty($list['cust_external_id']) || empty($list['cust_number'])) {
                    continue;
                }
                $lms_id = $this->resolveLmsCustomerIdByExternalId($list['cust_external_id'], $this->division_id);
                if (!$lms_id) {
                    continue;
                }
                $payment_info_array[$list['cust_number']] = array(
                    'cust_total_balance' => $this->GetCustomerBalance($lms_id),
                );
            }
        }

        return $this->s->get('setCustomerPaymentInfo', array($upload_date, $payment_info_array));
    }
    /** Uniwersalny upgrade **/
    public function PackageUpgrade($customerid, $subscription_id, $new_package_id, $new_package_date)
    {
        $this->_cleanCustomerCache($customerid);
        // force_upgrades_with_term_fee is a string flag in the API (not PHP bool)
        return $this->s->get('packageUpgrade', array(
            (string) $subscription_id,
            (string) $new_package_id,
            str_replace('/', '-', (string) $new_package_date),
            '1',
        ));
    }
    /** Pakiety prezenty **/
    public function AddExtraPackageForSubscription($customerid, $subscription_id, $package_id)
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('addExtraPackageForSubscription', array(
            (string) $subscription_id,
            (string) $package_id,
        ));
    }
}
