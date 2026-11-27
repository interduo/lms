<?php

/*
 *  LMS version 1.11-git
 *
 *  Copyright (C) 2001-2017 LMS Developers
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

/**
 * NotificationHandler
 *
 * @author Tomasz Chiliński <tomasz.chilinski@chilan.com>
 */
class JamboxNotificationHandler
{
    public function getSupportedActions(array $hook_data)
    {
        $hook_data['supported_actions']['jambox-locks'] = array(
            'params' => ACTION_PARAM_NONE,
        );

        return $hook_data;
    }

    private function toggleCustomerSuspendBilling($customerid, $suspend)
    {
        $args = array(
            'tv_suspend_billing' => $suspend,
            SYSLOG::RES_CUST => $customerid,
        );
        LMSDB::getInstance()->Execute('UPDATE customers SET tv_suspend_billing = ? WHERE id = ?', array_values($args));
        if ($SYSLOG = SYSLOG::getInstance()) {
            $SYSLOG->NewTransaction('lms-notify.php');
            $SYSLOG->AddMessage(SYSLOG::RES_CUST, SYSLOG::OPER_UPDATE, $args);
        }
    }

    public function notificationBlock(array $hook_data)
    {
        global $LMSTV;

        $customers = $hook_data['customers'];
        $actions = $hook_data['actions'];
        $quiet = $hook_data['quiet'];
        $debug = $hook_data['debug'];

        if (empty($customers) || empty($actions) || !isset($actions['jambox-locks'])) {
            return $hook_data;
        }

        foreach ($customers as $customerid) {
            $cust_number = $LMSTV->ExistsInLMS($customerid);
            if (empty($cust_number)) {
                continue;
            }
            $accounts = $LMSTV->CustomerGetSubscriptions($customerid, $cust_number);
            if (empty($accounts)) {
                continue;
            }
            $locked = 0;
            $failed = 0;
            foreach ($accounts as $account) {
                try {
                    if (!$debug) {
                        $LMSTV->AccountLock($customerid, $account['account_id']);
                    }
                    $locked++;
                    if (!$quiet) {
                        printf("[block/jambox-locks] Customer: #%d, Account: #%d" . PHP_EOL, $customerid, $account['account_id']);
                    }
                } catch (Exception $e) {
                    $failed++;
                    echo 'CustomerID: ' . $customerid . ' AccountID: ' . $account['account_id']
                        . ' Error: ' . $e->getMessage() . PHP_EOL;
                }
            }

            if (!$debug && $locked > 0 && $failed === 0) {
                $this->toggleCustomerSuspendBilling($customerid, 1);
            }
        }

        return $hook_data;
    }

    public function notificationUnblock(array $hook_data)
    {
        global $LMSTV;

        $customers = $hook_data['customers'];
        $actions = $hook_data['actions'];
        $quiet = $hook_data['quiet'];
        $debug = $hook_data['debug'];

        if (empty($customers) || empty($actions) || !isset($actions['jambox-locks'])) {
            return $hook_data;
        }

        foreach ($customers as $customerid) {
            $cust_number = $LMSTV->ExistsInLMS($customerid);
            if (empty($cust_number)) {
                continue;
            }
            $accounts = $LMSTV->CustomerGetSubscriptions($customerid, $cust_number);
            if (empty($accounts)) {
                continue;
            }
            $unlocked = 0;
            $failed = 0;
            foreach ($accounts as $account) {
                try {
                    if (!$debug) {
                        $LMSTV->AccountUnlock($customerid, $account['account_id']);
                    }
                    $unlocked++;
                    if (!$quiet) {
                        printf("[unblock/jambox-locks] Customer: #%d, Account: #%d" . PHP_EOL, $customerid, $account['account_id']);
                    }
                } catch (Exception $e) {
                    $failed++;
                    echo 'CustomerID: ' . $customerid . ' AccountID: ' . $account['account_id']
                        . ' Error: ' . $e->getMessage() . PHP_EOL;
                }
            }

            if (!$debug && $unlocked > 0 && $failed === 0) {
                $this->toggleCustomerSuspendBilling($customerid, 0);
            }
        }

        return $hook_data;
    }
}
