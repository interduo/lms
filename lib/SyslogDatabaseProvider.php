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

class SyslogDatabaseProvider implements SyslogHistoryProviderInterface
{
    private $DB;
    private $userid;
    private $module;
    private $transid = 0;

    public function __construct($DB)
    {
        $this->DB = $DB;
    }

    private function insert(string $query, array $params): void
    {
        if ($this->DB->Execute($query, $params) <= 0) {
            throw new RuntimeException('Unable to write audit record');
        }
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
            $this->insert(
                'INSERT INTO logtransactions (time, userid, module) VALUES(?NOW?, ?, ?)',
                array($this->userid, $this->module)
            );
            $this->transid = $this->DB->GetLastInsertID('logtransactions');
            if (!$this->transid) {
                throw new RuntimeException('Missing audit transaction ID');
            }
        }

        $this->insert(
            'INSERT INTO logmessages (transactionid, resource, operation) VALUES(?, ?, ?)',
            array($this->transid, $resource, $operation)
        );
        $id = $this->DB->GetLastInsertID('logmessages');
        if (!$id) {
            throw new RuntimeException('Missing audit message ID');
        }

        foreach ($keys as $key) {
            $this->insert(
                'INSERT INTO logmessagekeys (logmessageid, name, value) VALUES(?, ?, ?)',
                array($id, $key['name'], $key['value'])
            );
        }
        foreach ($data as $property) {
            $this->insert(
                'INSERT INTO logmessagedata (logmessageid, name, value) VALUES(?, ?, ?)',
                array($id, $property['name'], $property['value'])
            );
        }
    }

    public function getTransactions($params)
    {
        $key = (!empty($params['key']) ? $params['key'] : '');
        $value = (isset($params['value']) && preg_match('/^[0-9]+$/', $params['value']) ? $params['value'] : '');
        $propname = (!empty($params['propname']) ? $params['propname'] : '');
        $propvalue = ($params['propvalue'] ?? '');
        $userid = (!empty($params['userid']) ? intval($params['userid']) : null);
        $module = isset($params['module']) && strlen($params['module']) ? $params['module'] : null;
        $offset = (!empty($params['offset']) ? intval($params['offset']) : 0);
        $limit = (!empty($params['limit']) ? intval($params['limit']) : 20);
        $order = (isset($params['order']) && preg_match('/ASC/i', $params['order']) ? 'ASC' : 'DESC');
        $datefrom = (!empty($params['datefrom']) ? intval($params['datefrom']) : 0);
        $dateto = (!empty($params['dateto']) ? intval($params['dateto']) : 0);
        $resource = (!empty($params['resource']) ? $params['resource'] : 0);

        $args = array();
        $where = array();
        $joins = array();
        if ($key != '' && strval($value) != '') {
            $joins[] = 'JOIN logmessagekeys lmk ON lmk.logmessageid = lm.id';
            $where[] = 'lmk.name = ? AND lmk.value ' . (empty($value) ? '>' : '=') . ' ?';
            $args[] = $key;
            $args[] = $value;
        }
        if ($propname != '' && $propvalue != '') {
            $joins[] = 'JOIN logmessagedata lmd ON lmd.logmessageid = lm.id';
            $where[] = 'lmd.name = ? AND lmd.value ?LIKE? ?';
            $args[] = $propname;
            $args[] = '%' . $propvalue . '%';
        }
        if ($resource) {
            $where[] = 'lm.resource = ?';
            $args[] = $resource;
        }
        if ($userid) {
            $where[] = 'lt.userid = ?';
            $args[] = $userid;
        }
        if ($module) {
            $where[] = 'lt.module = ?';
            $args[] = $module;
        }
        if ($datefrom) {
            $where[] = 'lt.time >= ?';
            $args[] = $datefrom;
        }
        if ($dateto) {
            $where[] = 'lt.time <= ?';
            $args[] = $dateto;
        }
        $trans = $this->DB->GetAll(
            'SELECT DISTINCT lt.id, lt.time, lt.userid, u.login, lt.module FROM logtransactions lt
            JOIN logmessages lm ON lm.transactionid = lt.id
            LEFT JOIN users u ON u.id = lt.userid ' . implode(' ', $joins)
            . (!empty($where) ? ' WHERE ' . implode(' AND ', $where) : '')
            . ' ORDER BY lt.id ' . $order
            . ' LIMIT ' . $limit . (!empty($offset) ? ' OFFSET ' . $offset : ''),
            $args
        );

        return $trans;
    }

    public function getTransactionDetails(array $transactionIds): array
    {
        if (empty($transactionIds)) {
            return array(array(), array(), array());
        }

        $messages = $this->DB->GetAll(
            'SELECT lm.transactionid, lm.id, resource, operation FROM logmessages lm
            WHERE lm.transactionid IN ?
            ORDER BY transactionid, lm.id',
            array($transactionIds)
        );
        $transaction_messages = array();
        if (!empty($messages)) {
            foreach ($messages as $message) {
                $transactionid = $message['transactionid'];
                $messageid = $message['id'];
                $transaction_messages[$transactionid][$messageid] = $message;
            }
        }

        $keys = $this->DB->GetAll(
            'SELECT m.transactionid, m.id, k.name, k.value FROM logmessagekeys k
            JOIN logmessages m ON m.id = k.logmessageid
            WHERE m.transactionid IN ?
            ORDER BY m.transactionid, m.id, k.name',
            array($transactionIds)
        );
        $transaction_keys = array();
        if (!empty($keys)) {
            foreach ($keys as $key) {
                $transactionid = $key['transactionid'];
                $transaction_keys[$transactionid][] = $key;
            }
        }

        $data = $this->DB->GetAll(
            'SELECT m.transactionid, m.id, d.name, d.value FROM logmessagedata d
            JOIN logmessages m ON m.id = d.logmessageid
            WHERE m.transactionid IN ?
            ORDER BY m.transactionid, m.id, d.name',
            array($transactionIds)
        );
        $transaction_data = array();
        if (!empty($data)) {
            foreach ($data as $d) {
                $transactionid = $d['transactionid'];
                $transaction_data[$transactionid][] = $d;
            }
        }

        return array($transaction_messages, $transaction_keys, $transaction_data);
    }

    public function getResourcePropertyNames($type)
    {
        $names = $this->DB->GetCol('SELECT DISTINCT name FROM logmessagedata lmd
			JOIN logmessages lm ON lm.id = lmd.logmessageid
			WHERE lm.resource = ? ORDER BY name', array($type));
        return $names;
    }

    public function getResourcePropertyValues($type, $name)
    {
        $values = $this->DB->GetCol(
            'SELECT DISTINCT value FROM logmessagedata lmd
			JOIN logmessages lm ON lm.id = lmd.logmessageid
			WHERE lm.resource = ? AND lmd.name = ? AND lmd.value <> ? ORDER BY value LIMIT 20',
            array($type, $name, '')
        );
        return $values;
    }

    public function getResourceProperties($resource, $resourceKey)
    {
        $type = $resource['type'];
        $id = $resource['id'];
        $date = empty($resource['date']) ? time() : intval($resource['date']);
        // get all possible resource properties
        $names = $this->GetResourcePropertyNames($type);
        if (empty($names)) {
            return null;
        }
        $result = array();
        // check if resource has already been deleted
        $value = $this->DB->GetOne(
            'SELECT lmk.value FROM logmessagekeys lmk
			JOIN logmessages lm ON lm.id = lmk.logmessageid
			JOIN logtransactions lt ON lt.id = lm.transactionid
			WHERE lmk.name = ? AND lmk.value = ?
				AND lt.time < ? AND lm.operation = ?
				AND lm.resource = ?
			ORDER BY lm.id DESC LIMIT 1',
            array($resourceKey, $id, $date,
                SYSLOG::OPER_DELETE,
            $type)
        );
        if (!empty($value)) {
            return null;
        }
        // get all resource property values
        foreach ($names as $name) {
            $value = $this->DB->GetCol(
                'SELECT lmd.value FROM logmessagedata lmd
				JOIN logmessages lm ON lm.id = lmd.logmessageid
				JOIN logmessagekeys lmk ON lmk.logmessageid = lm.id
				JOIN logtransactions lt ON lt.id = lm.transactionid
				WHERE lmk.name = ? AND lmk.value = ? AND lmd.name = ?
					AND lt.time <= ? AND lm.operation IN (?, ?)
					AND lm.resource = ?
				ORDER BY lm.id DESC LIMIT 1',
                array($resourceKey, $id, $name, $date,
                    SYSLOG::OPER_ADD,
                SYSLOG::OPER_UPDATE,
                $type)
            );
            if (!empty($value)) {
                $result[$name] = $value[0];
            }
        }
        return $result;
    }
}
