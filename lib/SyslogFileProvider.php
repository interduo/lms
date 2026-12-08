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

class SyslogFileProvider implements SyslogProviderInterface
{
    private string $filename;
    private array $transaction = array();

    public function __construct(string $filename)
    {
        $this->filename = $filename;
    }

    public function newTransaction($module, $userid): void
    {
        $this->transaction = array(
            'id' => bin2hex(random_bytes(16)),
            'time' => time(),
            'userid' => $userid,
            'module' => $module,
        );
    }

    public function addMessage($resource, $operation, array $data, array $keys): void
    {
        // Require an existing regular file, provisioned with restrictive permissions.
        // Do not create a potentially world-readable audit log.
        $record = json_encode(array(
            'transaction' => $this->transaction,
            'resource' => $resource,
            'operation' => $operation,
            'keys' => $keys,
            'data' => $data,
        ), JSON_INVALID_UTF8_SUBSTITUTE);

        if ($record === false || !is_file($this->filename)
            || @file_put_contents($this->filename, $record . PHP_EOL, FILE_APPEND | LOCK_EX) === false
        ) {
            error_log('LMS: unable to write to the configured audit log file');
        }
    }
}
