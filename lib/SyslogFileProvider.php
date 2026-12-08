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
        // Open without creating a file, including during log rotation.
        clearstatcache(true, $this->filename);
        if (strpos($this->filename, '://') !== false || !is_file($this->filename)) {
            throw new RuntimeException('Audit log must be an existing regular file');
        }

        $record = json_encode(array(
            'transaction' => $this->transaction,
            'resource' => $resource,
            'operation' => $operation,
            'keys' => $keys,
            'data' => $data,
        ), JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . PHP_EOL;

        $stream = @fopen($this->filename, 'r+b');
        if ($stream === false) {
            throw new RuntimeException('Unable to open audit log');
        }
        try {
            $stat = fstat($stream);
            // Permit owner read/write and optional group read (0600 or 0640).
            if ($stat === false || ($stat['mode'] & 0170000) !== 0100000
                || !in_array($stat['mode'] & 07777, array(0600, 0640), true)
            ) {
                throw new RuntimeException('Unsafe audit log permissions');
            }
            if (!flock($stream, LOCK_EX) || fseek($stream, 0, SEEK_END) !== 0) {
                throw new RuntimeException('Unable to lock audit log');
            }
            $offset = ftell($stream);
            if ($offset === false) {
                throw new RuntimeException('Unable to determine audit log position');
            }
            if (fwrite($stream, $record) !== strlen($record) || !fflush($stream)) {
                ftruncate($stream, $offset);
                throw new RuntimeException('Unable to append complete audit record');
            }
        } finally {
            fclose($stream);
        }
    }
}
