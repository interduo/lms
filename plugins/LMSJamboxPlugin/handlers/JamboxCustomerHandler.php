<?php

/*
 *  LMS version 1.11-git
 *
 *  Copyright (C) 2001-2015 LMS Developers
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
 * CustomerHandler
 *
 * @author Tomasz Chiliński <tomasz.chilinski@chilan.com>
 */
class JamboxCustomerHandler
{
    public function customerInfoBeforeDisplay(array $hook_data)
    {
        global $LMSTV, $SESSION;

        $SMARTY = $hook_data['smarty'];
        $customerid = $hook_data['customerinfo']['id'];
        require_once(PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSJamboxPlugin::PLUGIN_DIRECTORY_NAME
            . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'customer.tv.inc.php');

        return $hook_data;
    }

    public function customerEditBeforeDisplay(array $hook_data)
    {
        global $LMSTV, $SESSION;

        $SMARTY = $hook_data['smarty'];
        $customerid = $hook_data['customerinfo']['id'];
        require_once(PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSJamboxPlugin::PLUGIN_DIRECTORY_NAME
            . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'customer.tv.inc.php');

        return $hook_data;
    }

    public function customerEditAfterSubmit(array $hook_data)
    {
        $customerdata = &$hook_data['customerdata'];
        $args = array(
            'tv_suspend_billing' => isset($customerdata['tv_suspend_billing']) ? $customerdata['tv_suspend_billing'] : 0,
            SYSLOG::RES_CUST => $customerdata['id'],
        );
        LMSDB::getInstance()->Execute('UPDATE customers SET tv_suspend_billing = ? WHERE id = ?', array_values($args));
        if ($SYSLOG = SYSLOG::getInstance()) {
            $SYSLOG->AddMessage(SYSLOG::RES_CUST, SYSLOG::OPER_UPDATE, $args);
        }

        return $hook_data;
    }

    public function customerSearchBeforeDisplay(array $hook_data)
    {
        $consents = $hook_data['customer-consents'];
        $smarty = $hook_data['smarty'];

        $consents['jambox_tv_suspend_billing'] = array(
            'label' => trans("Wstrzymane fakturowanie za TV JAMBOX z SMS SGT"),
            'name' => 'jambox_tv_suspend_billing',
            'type' => 'boolean',
        );
        $smarty->assign('_CCONSENTS', $consents);

        return $hook_data;
    }

    public function getCustomerListPrepareConditions(array $hook_data)
    {
        $consents = $hook_data['customer-consents'];

        if (isset($consents['jambox_tv_suspend_billing']) && $consents['jambox_tv_suspend_billing'] >= 0) {
            $hook_data['customer-consent-conditions'] = array(
                'c.tv_suspend_billing = ' . intval($consents['jambox_tv_suspend_billing']),
            );
        }

        return $hook_data;
    }

    public function nodeInfoBeforeDisplay(array $hook_data)
    {
        global $LMSTV, $SESSION;

        $SMARTY = $hook_data['smarty'];
        $customerid = $hook_data['nodeinfo']['ownerid'];
        require_once(PLUGINS_DIR . DIRECTORY_SEPARATOR . LMSJamboxPlugin::PLUGIN_DIRECTORY_NAME
            . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . 'customer.tv.inc.php');

        return $hook_data;
    }
}
