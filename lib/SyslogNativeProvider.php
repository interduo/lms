<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2017 LMS Developers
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

class SyslogNativeProvider implements SyslogProviderInterface
{
    private $module;
    private $userid;

    public function newTransaction($module, $userid): void
    {
        $this->module = $module;
        $this->userid = $userid;
    }

    public function addMessage($resource, $operation, array $data, array $keys): void
    {
        $context = array_column($data, 'value', 'name');
        // Authentication messages contain no credentials. Keep the existing
        // human-readable format for syslog consumers such as fail2ban.
        if (isset($context['auth_message'], $context['level'])) {
            $message = $context['auth_message'];
            $message .= ' client_ip=' . ($context['client_ip'] ?: 'unknown');
            if (isset($context['peer_ip'])) {
                $message .= ' peer_ip=' . ($context['peer_ip'] ?: 'unknown');
            }
            if (isset($context['customer_id'])) {
                $message = 'Customer ID ' . $context['customer_id'] . ': ' . lcfirst($message);
            }
            if (isset($context['user_id'])) {
                $message .= ' user_id=' . $context['user_id'];
            }
            writesyslog($message, (int) $context['level']);
        }
    }
}
