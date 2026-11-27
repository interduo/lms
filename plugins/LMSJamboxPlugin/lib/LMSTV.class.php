<?php

/*
 * Aplikacja IPTV versja 1.2
 * 2011 ITMSOFT
 * 1.2.1 23/08/2011 19:00:00

 *  Modyfikacja: Aplikacja IPTV versja 1.2
 *  2014 SGT
 *  1.2.1 23/08/2011 19:00:00
*/

set_include_path(PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSJamboxPlugin::PLUGIN_DIRECTORY_NAME
    . DIRECTORY_SEPARATOR . 'lib' . PATH_SEPARATOR . get_include_path());

/*
require_once "Zend/Loader.php";
require_once "Zend/XmlRpc/Client.php";
require_once "Zend/Cache.php";
require_once "Zend/Paginator.php";

function __autoload($class)   {
    Zend_Loader::loadClass($class);
}
*/

class send
{
    private $h = null;
    private $auth_data = null;

    public static function getInstance()
    {

        static $instance;
        if (!isset($instance)) {
            $c = __CLASS__;
            $instance = new $c;

            try {
                $instance->h = new Zend_XmlRpc_Client(ConfigHelper::getConfig('jambox.server', 'https://sms.sgtsa.pl/sms/xmlrpc'));
                $instance->h->getHttpClient()->setHeaders(array('User-Agent: LMS SGT'));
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
    public function setTimeout($timeout)
    {
        if (!$this->h) {
            throw new Exception('Jambox API client is not initialized');
        }
        $this->h->getHttpClient()->setConfig(array('timeout' => $timeout));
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
            throw new Exception($e->getMessage(), $e->getCode());
        }
    }
    public function dump_backtrace()
    {
        $t = debug_backtrace();
        $tmp = '';
        unset($t[0]);
        $t = array_reverse($t);
        foreach ($t as $k => $v) {
            $tmp .= $v['function']  .'(' .(@implode(',', $v["args"])). ') >> ';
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
            session_start();
        }
        parent::__construct($DB, $AUTH, $SYSLOG);
        $this->s = send::getInstance();
        $this->smsurl = substr(ConfigHelper::getConfig('jambox.server', 'https://sms.sgtsa.pl/sms/xmlrpc'), 0, -6);
        $frontendOptions = array(
            'lifetime' => ConfigHelper::getConfig('jambox.cache_lifetime', 472000),
            'debug_header' => true, // for debugging
            'regexps' => array(
                '^/$' => array('cache' => true),
                '^/index/' => array('cache' => true),
                '^/article/' => array('cache' => false),
                '^/article/view/' => array(
                    'cache' => true,
                    'cache_with_post_variables' => true,
                    'make_id_with_post_variables' => true,
                ),
            ),
        );
        $backendOptions = array('cache_dir' => PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSJamboxPlugin::PLUGIN_DIRECTORY_NAME
            . DIRECTORY_SEPARATOR . 'tmp');
        $this->tv_cache = Zend_Cache::factory('Page', 'File', $frontendOptions, $backendOptions);
        $_SESSION['tv_cache'] = ConfigHelper::checkValue(ConfigHelper::getConfig('jambox.cache', '1'));
        $this->s->setTimeout(intval(ConfigHelper::getConfig('jambox.http_timeout', 10)));
    }
    public function cleanCache()
    {
        $this->tv_cache->clean(Zend_Cache::CLEANING_MODE_ALL);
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
        if ($id !== '' && $id !== null) {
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
    public function CustomerExport($customerid)
    {
        $customeradd = $this->DB->GetRow('SELECT c.* FROM '
            . ($this->DB->ResourceExists('customeraddressview', LMSDB::RESOURCE_TYPE_VIEW) ? 'customeraddressview' : 'customers') .' c
			WHERE c.id = ?', array($customerid));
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
        if ($customeradd['tv_cust_number']) {
            $mode = 'edit';
            $cust_number = $customeradd['tv_cust_number'];
        } else {
            $mode = 'add';
            $cust_number = null;
            $cust_list = $this->CustomerList();
            if (!empty($cust_list)) {
                foreach ($cust_list as $cust) {
                    if ($cust['cust_external_id'] == $customerid) {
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
                'cust_external_id' => $customeradd['id'],
            );
            $cust_data['cust_email'] = empty($customeradd['emails']) ? '' : $customeradd['emails'][0];
            $cust_data['cust_phone1'] = empty($customeradd['phones']) ? '' : $customeradd['phones'][0];
            $cust_data['cust_phone2'] = count($customeradd['phones']) >= 2 ? $customeradd['phones'][1] : '';
            if ($mode == 'edit') {
                $this->DB->Execute('UPDATE customers SET tv_cust_number=? WHERE id=?', array($cust_number, $customerid));
                $this->s->get('custEdit', array($cust_number, $cust_data));
            } else {
                $cust_data['cust_vod_pin']      = rand(1000, 9999);
                $cust_data['cust_master_pin']   = rand(1000, 9999);
                $cust_number = $this->s->get('custAdd', array($cust_data));
                $this->DB->Execute('UPDATE customers SET tv_cust_number=? WHERE id=?', array($cust_number, $customerid));
            }
            $this->_cleanCustomerCache($customerid);
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('customer'));
            }
            return $cust_number;
    }
    public function CustomerUpdateExternalID($cust_data)
    {
        if (preg_match('/^[0-9]+$/', $cust_data['cust_external_id'])) {
            $this->DB->Execute(
                'UPDATE customers SET tv_cust_number = ? WHERE id = ?',
                array(
                    $cust_data['cust_number'],
                    $cust_data['cust_external_id'],
                )
            );
        } elseif ($this->DB->ResourceExists('customerextids', LMSDB::RESOURCE_TYPE_TABLE)) {
            $this->DB->Execute(
                'UPDATE customers SET tv_cust_number = ?
                WHERE id = (SELECT customerid FROM customerextids WHERE extid = ? LIMIT 1)',
                array(
                    $cust_data['cust_number'],
                    $cust_data['cust_external_id'],
                )
            );
        } elseif ($this->DB->ResourceExists('customers.extid', LMSDB::RESOURCE_TYPE_COLUMN)) {
            $this->DB->Execute(
                'UPDATE customers SET tv_cust_number = ? WHERE extid = ?',
                array(
                    $cust_data['cust_number'],
                    $cust_data['cust_external_id'],
                )
            );
        }
        $this->s->get('custEdit', array($cust_data['cust_number'], $cust_data));
        $this->_cleanCustomerCache($cust_data['cust_external_id']);
        if ($_SESSION['tv_cache']) {
            $this->tv_cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('customer'));
        }
    }
    public function CustomerGetNumber($id)
    {
        $cust_number = $this->DB->GetOne('SELECT tv_cust_number FROM customers WHERE id = ?', array($id));
        if ($cust_number) {
            return $cust_number;
        } else {
            return false;
        }
    }
    public function ExistsInLMS($customerid)
    {
        $cust_number = $this->DB->GetOne('SELECT tv_cust_number FROM customers WHERE id = ?', array($customerid));
        if ($cust_number) {
            return $cust_number;
        } else {
            return false;
        }
    }
    public function GetCustomer($id, $short = false)
    {
        $data['tv_cust_number'] = $this->DB->GetOne('SELECT tv_cust_number FROM customers WHERE id = ?', array($id));
        if ((int)$data['tv_cust_number']) {
            $data = $this->CustomerList($data['tv_cust_number']);
        }
        return $data;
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
        if (!$_SESSION['tv_cache'] || !$res = $this->tv_cache->load($cache_name)) {
            $res = $this->s->get('packageGetAll');
            $this->updatePackagePrices($res);
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->save($res, $cache_name, array('packagelist'));
            }
        }
        return $res;
    }
    public function PackageGetAvail($customerid, $account_id)
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $account_id;
        if (!$_SESSION['tv_cache'] || !$res = $this->tv_cache->load($cache_name)) {
            $res = $this->s->get('packageGetAvail', array($account_id));
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$customerid));
            }
        }
        return $res;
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
        if (!(int)$cust_number) {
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
        if (!$_SESSION['tv_cache'] || !$res = $this->tv_cache->load($cache_name)) {
            $res = $this->s->get('stbGetRegistered', array($show_mode));
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->save($res, $cache_name, array('stblist'));
            }
        }
        return $res;
    }
    //public function CustomerList($cust_number = null){
    public function CustomerList($cust_number = '')
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $cust_number;
        $id = null;
        if ((int)$cust_number) {
            $id = $this->DB->GetOne('SELECT id FROM customers WHERE tv_cust_number = ?', array($cust_number));
        }
        if (!$_SESSION['tv_cache'] || !$res = $this->tv_cache->load($cache_name)) {
            try {
                $res = $this->s->get('custList', array($cust_number));
            } catch (Exception $e) {
                //var_dump($e);
                //$res = $e->getMessage();
                $res = null;
            }
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$id));
            }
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
        if (!$_SESSION['tv_cache'] || !$res = $this->tv_cache->load($cache_name)) {
            $res = $this->s->get('meldingerList', array($cust_number));
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->save($res, $cache_name, array('customermsgs', 'customermsgs'.$customerid));
            }
        }
        return $res;
    }
    public function MeldingerDel($ids = null, $customerid = null, $cust_number = null)
    {
        $res = null;
        if ($customerid && ($cust_number === null || $cust_number === '')) {
            $cust_number = $this->DB->GetOne('SELECT tv_cust_number FROM customers WHERE id = ?', array((int) $customerid));
        }
        if ($cust_number !== null && $cust_number !== '' && $cust_number !== false) {
            $res = $this->s->get('meldingerDel', array(null, (string) $cust_number));
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('customermsgs', 'customermsgs'.$customerid));
            }
        }
        if (is_array($ids)) {
            $res = $this->s->get('meldingerDel', array($ids));
        }
        if ($_SESSION['tv_cache']) {
            $this->tv_cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('customermsgs'));
        }
        return $res;
    }
    public function MeldingerSend($customerid, $msg_body, $msg_teaser_valid_from, $msg_teaser_valid_to, $msg_body_extended, $msg_valid_from, $msg_valid_to, $msg_prio, $msg_show_priority)
    {
        $cust_number = null;
        if ($customerid) {
            $cust_number = (string)$this->DB->GetOne('SELECT tv_cust_number FROM customers WHERE id = ?', array((int)$customerid));
        }
        $res = $this->s->get('meldingerSend', array($cust_number, $msg_body, $msg_teaser_valid_from, $msg_teaser_valid_to, $msg_body_extended, $msg_valid_from, $msg_valid_to, $msg_prio, $msg_show_priority));
        if ($_SESSION['tv_cache']) {
            $this->tv_cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('customermsgs', 'customermsgs'.$customerid));
        }
        return $res;
    }
    public function StbUnlink($customerid, $account_id, $stb_mac)
    {
        $_SESSION['stbsearch'] = null;
        $this->_cleanCustomerCache($customerid);
        $this->_cleanSTBListCache();
        return $this->s->get('stbUnlink', array($account_id, $stb_mac));
    }
    public function StbLink($customerid, $account_id, $stb_mac, $subnet_id, $cust_order_id)
    {
        $_SESSION['stbsearch'] = null;
        $this->_cleanCustomerCache($customerid);
        $this->_cleanSTBListCache();
        return $this->s->get('stbLink', array($account_id, $stb_mac, $subnet_id, $cust_order_id));
    }
    public function StbRemove($stb_mac)
    {
        $_SESSION['stbsearch'] = null;
        $this->_cleanSTBListCache();
        return $this->s->get('stbRemove', array($stb_mac));
    }
    public function StbRegister($stb_mac, $stb_serial, $stb_model)
    {
        $_SESSION['stbsearch'] = null;
        $this->_cleanSTBListCache();
        return $this->s->get('stbRegister', array($stb_mac, $stb_serial, $stb_model));
    }

    public function StbChangeSubnet($customerid, $stb_mac, $subnet_id)
    {
        $_SESSION['stbsearch'] = null;

        $this->_cleanCustomerCache($customerid);
        $this->_cleanSTBListCache();

        return $this->s->get('stbChangeSubnet', array($stb_mac, $subnet_id));
    }

    private function getPackagePrices(&$accounts)
    {
        $now = time();
        foreach ($accounts as &$account) {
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
        if (!$_SESSION['tv_cache'] || !$res = $this->tv_cache->load($cache_name)) {
            try {
                $res = $this->s->get('custGetSubscriptions', array($cust_number));
            } catch (Exception $e) {
                $res = array();
            }
            if (!$res) {
                $res = array();
            }
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$customerid));
            }
        }
        $this->getPackagePrices($res);
        return $res;
    }
    public function AccountGetSTB($customerid, $account_id)
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $account_id;
        if (!$_SESSION['tv_cache'] || !$res = $this->tv_cache->load($cache_name)) {
            $res = $this->s->get('accountGetSTB', array((string)$account_id));
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$customerid));
            }
        }
        return $res;
    }
    public function GetPackagesForUpgrade($customerid, $subscription_id)
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $subscription_id;
        if (!$_SESSION['tv_cache'] || !$res = $this->tv_cache->load($cache_name)) {
            $res = $this->s->get('getPackagesForUpgrade', array((string)$subscription_id));
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$customerid));
            }
        }
        return $res;
    }
    public function GetExtraPackagesForSubscription($customerid, $subscription_id)
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '') . '_' . $subscription_id;
        if (!$_SESSION['tv_cache'] || !$res = $this->tv_cache->load($cache_name)) {
            $res = $this->s->get('getExtraPackagesForSubscription', array((string)$subscription_id));
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->save($res, $cache_name, array('customer'.$customerid));
            }
        }
        return $res;
    }
    public function SubnetList()
    {
        $cache_name = __FUNCTION__ . ($this->division_id ? '_' . $this->division_id : '');
        if (!$_SESSION['tv_cache'] || !$res = $this->tv_cache->load($cache_name)) {
            $res = $this->s->get('subnetList');
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->save($res, $cache_name, array('subnetlist'));
            }
        }
        return $res;
    }
    public function SubnetSplit($subnet_id, $subnet_name1 = "", $subnet_name2 = "")
    {
        if ($_SESSION['tv_cache']) {
            $this->tv_cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('subnetlist'));
        }
        $this->_cleanCustomerCache();
        $this->_cleanSTBListCache();
        return $this->s->get('subnetSplit', array($subnet_id, $subnet_name1, $subnet_name2));
    }

    public function PackagesValidate($account_id, $package_id)
    {
        $res = $this->s->get('packagesValidate', array($account_id, $package_id));
        return $res;
    }

    public function PackagesAdd($customerid, $account_id, $packages_id, $start_date = '')
    {
        $start_date = str_replace("/", "-", $start_date);
        $res = $this->s->get('packagesAdd', array($account_id, $packages_id, $start_date));
        $this->_cleanCustomerCache($customerid);
        return $res;
    }
    public function PackagesEntitle($customerid, $account_id, $packages_id, $start_date = '')
    {
        $start_date = str_replace("/", "-", $start_date);
        $res = $this->s->get('packagesEntitle', array($account_id, $packages_id, $start_date));
        $this->_cleanCustomerCache($customerid);
        return $res;
    }
    public function SubscriptionActivate($customerid, $account_id, $subscription_id)
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('subscriptionActivate', array($account_id, $subscription_id));
    }
    public function SubscriptionTerminate($customerid, $account_id, $subscription_id, $term_date, $term_fee = '', $term_desc = '')
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('subscriptionTerminate', array($account_id, $subscription_id, $term_date, $term_fee, $term_desc));
    }
    public function UpdatePin($customerid, $cust_master_pin, $cust_vod_pin)
    {
        $data = $this->GetCustomer($customerid);
        if ($data['cust_number']) {
            $cust_number = $data['cust_number'];
            $cust_data = array(
                'cust_master_pin'   => $cust_master_pin,
                'cust_vod_pin'      => $cust_vod_pin,
            );
            $this->s->get('custEdit', array($cust_number, $cust_data));
            $this->_cleanCustomerCache($customerid);
            if ($_SESSION['tv_cache']) {
                $this->tv_cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('customer'));
            }
        }
        return $cust_number;
    }
    private function _cleanCustomerCache($customerid = null)
    {
        if ($_SESSION['tv_cache']) {
            $this->tv_cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('customer'.$customerid));
        }
    }
    private function _cleanSTBListCache()
    {
        if ($_SESSION['tv_cache']) {
            $this->tv_cache->clean(Zend_Cache::CLEANING_MODE_MATCHING_ANY_TAG, array('stblist'));
        }
    }

    /* Funkcja ustawia bilans operatora w tvPanelu */
    public function setCustomerPaymentInfo()
    {
        $upload_date = Date("Y-m-d");
        $tv_cust_list = $this->CustomerList();
        $payment_info_array = array();
        if (!empty($tv_cust_list)) {
            foreach ($tv_cust_list as $list) {
                if (empty($list['cust_external_id']) || empty($list['cust_number'])) {
                    continue;
                }
                $payment_info_array[$list['cust_number']] = array(
                                        'cust_total_balance'    =>  $this->GetCustomerBalance($list['cust_external_id']),
                                        );
            }
        }

        return $this->s->get('setCustomerPaymentInfo', array($upload_date, $payment_info_array));
    }
    /** Uniwersalny upgrade **/
    public function PackageUpgrade($customerid, $subscription_id, $new_package_id, $new_package_date)
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('packageUpgrade', array($subscription_id, $new_package_id, $new_package_date, true));
    }
    /** Pakiety prezenty **/
    public function AddExtraPackageForSubscription($customerid, $subscription_id, $package_id)
    {
        $this->_cleanCustomerCache($customerid);
        return $this->s->get('addExtraPackageForSubscription', array($subscription_id, $package_id));
    }
}
