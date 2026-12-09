<?php

/*
 *  LMS version 1.11-git
 *
 *  (C) Copyright 2001-2019 LMS Developers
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

global $LMS,$SMARTY,$SESSION,$DB, $LMSTV;

//$cust_number = $LMSTV->ExistsInLMS($SESSION->id);
$cust_number = $LMSTV->ExistsInLMS($SESSION->id);

$cust_data = array();
$customertvjamboxaccounts = array();
$subnetlist = array();

if (!empty($cust_number)) {
    $cust_data              = $LMSTV->GetCustomer($SESSION->id);

    $customertvjamboxaccounts   = $LMSTV->CustomerGetSubscriptions($SESSION->id, $cust_number);
    if (!is_array($customertvjamboxaccounts)) {
        $customertvjamboxaccounts = array();
    }

    if (!empty($customertvjamboxaccounts)) {
        $subnetlist         = $LMSTV->SubnetList();
        if (!is_array($subnetlist)) {
            $subnetlist = array();
        }
        $tvmessagelist      = $LMSTV->MessagesList($SESSION->id, $cust_number);
    }
    $accblockednum          = 0;

    foreach ($customertvjamboxaccounts as $key => $acc) {
        if (!empty($acc['acc_closed'])) {
            unset($customertvjamboxaccounts[$key]);
            continue;
        }
        if (empty($acc['acc_active'])) {
            $accblockednum++;
        }
    }
    $api_jobs = array();
    foreach ($customertvjamboxaccounts as $key => $acc) {
        $api_jobs['stb' . $key] = array(
            'cache' => $LMSTV->tvCacheName('AccountGetSTB', $acc['account_id']),
            'method' => 'accountGetSTB',
            'params' => array((string) $acc['account_id']),
            'tags' => array('customer' . $SESSION->id),
        );
        $subscriptions = (isset($acc['subscriptions']) && is_array($acc['subscriptions']))
            ? $acc['subscriptions']
            : array();
        foreach ($subscriptions as $keyp => $pkg) {
            $api_jobs['ex' . $key . '_' . $keyp] = array(
                'cache' => $LMSTV->tvCacheName('GetExtraPackagesForSubscription', $pkg['subscription_id']),
                'method' => 'getExtraPackagesForSubscription',
                'params' => array((string) $pkg['subscription_id']),
                'tags' => array('customer' . $SESSION->id),
            );
        }
    }
    $prefetched = $LMSTV->fetchManyCached($api_jobs);

    foreach ($customertvjamboxaccounts as $key => $acc) {
        $stb_list = isset($prefetched['stb' . $key]) && is_array($prefetched['stb' . $key])
            ? $prefetched['stb' . $key]
            : array();
        foreach ($stb_list as $keys => $stb) {
            if (!is_array($stb)) {
                continue;
            }
            foreach ($subnetlist as $keysu => $subnet) {
                if ($subnet['subnet_id'] == $stb['subnet_id']) {
                    $stb_list[$keys]['subnet_name'] = $subnet['subnet_name'];
                }
            }
        }
        $subscriptions = (isset($acc['subscriptions']) && is_array($acc['subscriptions']))
            ? $acc['subscriptions']
            : array();
        $customertvjamboxaccounts[$key]['subscriptions'] = $subscriptions;
        foreach ($subscriptions as $keyp => $pkg) {
            $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_list'] = array();
            $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_count'] = 0;
            $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['pkg_base'] = (bool)preg_match('/pkg_base/', $pkg['pkg_class'] ?? '');
            $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_max'] = preg_match('/pkg_base\s*\(\s*(\d+)\s*\)/', $pkg['pkg_class'] ?? '', $m)
                ? (int) $m[1]
                : 0;
            $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_left'] = $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_max'];

            $pkg_extra = isset($prefetched['ex' . $key . '_' . $keyp]) ? $prefetched['ex' . $key . '_' . $keyp] : array();
            $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['pkg_extra'] = is_array($pkg_extra) ? $pkg_extra : array();

            foreach ($stb_list as $keys => $stb) {
                if (!is_array($stb)) {
                    continue;
                }
                if ($stb['cust_order_id'] == $pkg['cust_order_id']) {
                    $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_list'][] = $stb;
                    $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_count']++;
                    $customertvjamboxaccounts[$key]['subscriptions'][$keyp]['stb_left']--;
                }
            }
        }
    }
}

$SMARTY->assignByRef('cust_data', $cust_data);
$SMARTY->assignByRef('customertvjamboxaccounts', $customertvjamboxaccounts);
$SMARTY->assignByRef('subnetlist', $subnetlist);

$SMARTY->display('module:tvjambox.html');
