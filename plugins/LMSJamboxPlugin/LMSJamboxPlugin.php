<?php

/*
 *  LMS version 1.11-git
 *
 *  Copyright (C) 2001-2019 LMS Developers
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
 * LMSJamboxPlugin
 *
 * @author Tomasz Chiliński <tomasz.chilinski@chilan.com>
 */
class LMSJamboxPlugin extends LMSPlugin
{
    const PLUGIN_DIRECTORY_NAME = 'LMSJamboxPlugin';
    const PLUGIN_DB_VERSION = '2026112711';
    const PLUGIN_NAME = 'Jambox';
    const PLUGIN_ALIAS = 'jambox';
    const PLUGIN_DESCRIPTION = 'Jambox Platform Support';
    const PLUGIN_AUTHOR = 'SGT/ITM Soft,<br>Tomasz Chiliński &lt;tomasz.chilinski@chilan.com&gt;';
    const PLUGIN_DOC_URL = 'https://github.com/chilek/lms-plus/tree/jambox/plugins/LMSJamboxPlugin/doc';
    const PLUGIN_REPO_URL = 'https://git.lms-plus.org/jambox';

    public static function csrfToken()
    {
        global $SESSION;

        return !empty($SESSION->SID) ? hash_hmac('sha256', 'jambox-csrf', $SESSION->SID) : '';
    }

    public static function validateCsrfToken()
    {
        $token = self::csrfToken();
        $givenToken = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? null;

        return $token !== '' && is_string($givenToken) && hash_equals($token, $givenToken);
    }

    public static function writeAllowed()
    {
        return ConfigHelper::checkPrivilege('jambox_full_access') && self::validateCsrfToken();
    }

    public function registerHandlers()
    {
        $this->handlers = array(
            'smarty_initialized' => array(
                'class' => 'JamboxInitHandler',
                'method' => 'smartyInit'
            ),
            'modules_dir_initialized' => array(
                'class' => 'JamboxInitHandler',
                'method' => 'modulesDirInit'
            ),
            'menu_initialized' => array(
                'class' => 'JamboxInitHandler',
                'method' => 'menuInit'
            ),
            'access_table_initialized' => array(
                'class' => 'JamboxInitHandler',
                'method' => 'accessTableInit'
            ),
            'division_set_after' => array(
                'class' => 'JamboxInitHandler',
                'method' => 'divisionSetAfter',
            ),
            'documentadd_prepare_data' => array(
                'class' => 'JamboxDocumentHandler',
                'method' => 'documentAddPrepareData',
            ),
            'nodeinfo_before_display' => array(
                'class' => 'JamboxCustomerHandler',
                'method' => 'nodeInfoBeforeDisplay'
            ),
            'customerinfo_before_display' => array(
                'class' => 'JamboxCustomerHandler',
                'method' => 'customerInfoBeforeDisplay'
            ),
            'customeredit_before_display' => array(
                'class' => 'JamboxCustomerHandler',
                'method' => 'customerEditBeforeDisplay'
            ),
            'customeredit_after_submit' => array(
                'class' => 'JamboxCustomerHandler',
                'method' => 'customerEditAfterSubmit'
            ),
            'customersearch_before_display' => array(
                'class' => 'JamboxCustomerHandler',
                'method' => 'customerSearchBeforeDisplay',
            ),
            'get_customer_list_prepare_conditions' => array(
                'class' => 'JamboxCustomerHandler',
                'method' => 'getCustomerListPrepareConditions',
            ),
            'quicksearch_after_submit' => array(
                'class' => 'JamboxQuickSearchHandler',
                'method' => 'quicksearchAfterSubmit',
            ),
            'get_supported_actions' => array(
                'class' => 'JamboxNotificationHandler',
                'method' => 'getSupportedActions',
            ),
            'notification_blocks' => array(
                'class' => 'JamboxNotificationHandler',
                'method' => 'notificationBlock',
            ),
            'notification_unblocks' => array(
                'class' => 'JamboxNotificationHandler',
                'method' => 'notificationUnblock',
            ),
            'userpanel_lms_initialized' => array(
                'class' => 'JamboxInitHandler',
                'method' => 'userpanelLmsInit'
            ),
            'userpanel_smarty_initialized' => array(
                'class' => 'JamboxInitHandler',
                'method' => 'smartyInit'
            ),
            'userpanel_modules_dir_initialized' => array(
                'class' => 'JamboxInitHandler',
                'method' => 'userpanelModulesDirInit'
            ),
        );
    }
}
