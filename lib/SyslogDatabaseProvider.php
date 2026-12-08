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

class SyslogDatabaseProvider implements SyslogProviderInterface
{
    private $DB;
    private $userid;
    private $module;
    private $transid = 0;

    public function __construct($DB)
    {
        $this->DB = $DB;
    }

    public function getDatabase()
    {
        return $this->DB;
    }

    public function newTransaction($module, $userid): void
    {
        $this->module = $module;
        $this->userid = $userid;
        $this->transid = 0;
    }

    public function addMessage($resource, $operation, array $data, array $keys): void
    {
        if (empty($this->transid)) {
            $this->DB->Execute(
                'INSERT INTO logtransactions (time, userid, module) VALUES(?NOW?, ?, ?)',
                array($this->userid, $this->module)
            );
            $this->transid = $this->DB->GetLastInsertID('logtransactions');
        }

        $this->DB->Execute(
            'INSERT INTO logmessages (transactionid, resource, operation) VALUES(?, ?, ?)',
            array($this->transid, $resource, $operation)
        );
        $id = $this->DB->GetLastInsertID('logmessages');

        foreach ($keys as $key) {
            $this->DB->Execute(
                'INSERT INTO logmessagekeys (logmessageid, name, value) VALUES(?, ?, ?)',
                array($id, $key['name'], $key['value'])
            );
        }
        foreach ($data as $property) {
            $this->DB->Execute(
                'INSERT INTO logmessagedata (logmessageid, name, value) VALUES(?, ?, ?)',
                array($id, $property['name'], $property['value'])
            );
        }
    }
}
