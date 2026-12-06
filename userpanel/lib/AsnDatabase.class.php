<?php

/*
 *  LMS version 1.11-git
 *
 *  (C) Copyright 2001-2026 LMS Developers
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

class AsnDatabase
{
    private const RECORD_SIZE = 20;
    private const MIN_PEERS = 3;

    private static $handles = [];

    public static function getDirectory(): string
    {
        return (defined('CACHE_DIR') ? CACHE_DIR : sys_get_temp_dir()) . DIRECTORY_SEPARATOR . 'userpanel-asn';
    }

    public static function getFile(int $family): string
    {
        return self::getDirectory() . DIRECTORY_SEPARATOR . 'asn-ipv' . $family . '.bin';
    }

    private static function getKey(string $ip): ?array
    {
        $bytes = inet_pton($ip);
        if ($bytes === false) {
            return null;
        }
        if (strlen($bytes) === 16 && substr($bytes, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            $bytes = substr($bytes, 12);
        }

        return strlen($bytes) === 4 ? [4, $bytes . "\0\0\0\0"] : [6, substr($bytes, 0, 8)];
    }

    public static function isAvailable(): bool
    {
        return is_readable(self::getFile(4)) && is_readable(self::getFile(6));
    }

    public static function isPublicAddress(string $ip): bool
    {
        return !Utils::isPrivateAddress($ip)
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    public static function lookup(string $ip): ?int
    {
        $key = self::getKey($ip);
        if ($key === null) {
            return null;
        }

        [$family, $key] = $key;
        if (!isset(self::$handles[$family])) {
            $file = self::getFile($family);
            self::$handles[$family] = is_readable($file) ? fopen($file, 'rb') : false;
        }
        $handle = self::$handles[$family];
        if ($handle === false) {
            return null;
        }

        $low = 0;
        $high = intdiv(fstat($handle)['size'], self::RECORD_SIZE) - 1;
        $found = null;
        while ($low <= $high) {
            $middle = ($low + $high) >> 1;
            fseek($handle, $middle * self::RECORD_SIZE);
            $record = fread($handle, self::RECORD_SIZE);
            if (strlen($record) !== self::RECORD_SIZE) {
                return null;
            }
            if (strcmp(substr($record, 0, 8), $key) <= 0) {
                $found = $record;
                $low = $middle + 1;
            } else {
                $high = $middle - 1;
            }
        }

        if ($found === null || strcmp($key, substr($found, 8, 8)) > 0) {
            return null;
        }

        return unpack('N', substr($found, 16, 4))[1];
    }

    public static function getNetworkKey(string $ip, ?int $asn = null): string
    {
        if (isset($asn)) {
            return 'AS' . $asn;
        }

        $bytes = inet_pton($ip);
        if (strlen($bytes) === 16 && substr($bytes, 0, 12) === str_repeat("\0", 10) . "\xff\xff") {
            $bytes = substr($bytes, 12);
        }
        if (strlen($bytes) === 4) {
            return inet_ntop(substr($bytes, 0, 3) . "\0") . '/24';
        }

        return inet_ntop(substr($bytes, 0, 6) . str_repeat("\0", 10)) . '/48';
    }

    public static function convertDump(string $dumpFile, int $family, string $outputFile, int $minimumPrefixes): int
    {
        $handle = gzopen($dumpFile, 'rb');
        if ($handle === false) {
            throw new RuntimeException('cannot open ' . $dumpFile);
        }

        $records = [];
        while (($line = gzgets($handle)) !== false) {
            if (!preg_match('/^([0-9]+)\t([0-9a-f.:]+)\/([0-9]+)\t([0-9]+)\s*$/i', $line, $matches)
                || $matches[4] < self::MIN_PEERS) {
                continue;
            }

            $length = intval($matches[3]);
            $bytes = inet_pton($matches[2]);
            if ($bytes === false || strlen($bytes) !== ($family === 4 ? 4 : 16) || $length < 1 || $length > ($family === 4 ? 32 : 64)) {
                continue;
            }

            $records[] = ($family === 4 ? $bytes . "\0\0\0\0" : substr($bytes, 0, 8))
                . chr($length)
                . pack('n', 65535 - min(65535, intval($matches[4])))
                . pack('N', $matches[1]);
        }
        gzclose($handle);

        if (count($records) < $minimumPrefixes) {
            throw new RuntimeException('too few IPv' . $family . ' prefixes in ' . $dumpFile . ': ' . count($records));
        }

        sort($records, SORT_STRING);

        $output = fopen($outputFile, 'wb');
        if ($output === false) {
            throw new RuntimeException('cannot write ' . $outputFile);
        }

        $count = self::flatten($records, $output);
        if (!fclose($output)) {
            throw new RuntimeException('cannot write ' . $outputFile);
        }

        return $count;
    }

    private static function flatten(array &$records, $output): int
    {
        $stack = [];
        $position = 0;
        $pending = null;
        $count = 0;
        $previous = null;

        $emit = function ($start, $end, $asn) use (&$pending, &$count, $output) {
            if (isset($pending) && $pending[2] === $asn && $pending[1] + 1 === $start) {
                $pending[1] = $end;
                return;
            }
            if (isset($pending)) {
                fwrite($output, pack('JJN', $pending[0] ^ PHP_INT_MIN, $pending[1] ^ PHP_INT_MIN, $pending[2]));
                $count++;
            }
            $pending = [$start, $end, $asn];
        };

        foreach ($records as $record) {
            if ($previous !== null && substr($record, 0, 9) === $previous) {
                continue;
            }
            $previous = substr($record, 0, 9);

            $start = unpack('J', $record)[1] ^ PHP_INT_MIN;
            $length = ord($record[8]);
            $end = $start | (PHP_INT_MAX >> ($length - 1));
            $asn = unpack('N', substr($record, 11, 4))[1];
            if ($end === PHP_INT_MAX) {
                continue;
            }

            while (!empty($stack) && end($stack)[0] < $start) {
                [$stackEnd, $stackAsn] = array_pop($stack);
                if ($position <= $stackEnd) {
                    $emit($position, $stackEnd, $stackAsn);
                }
                $position = $stackEnd + 1;
            }
            if (!empty($stack) && $position < $start) {
                $emit($position, $start - 1, end($stack)[1]);
            }
            $position = $start;
            $stack[] = [$end, $asn];
        }

        while (!empty($stack)) {
            [$stackEnd, $stackAsn] = array_pop($stack);
            if ($position <= $stackEnd) {
                $emit($position, $stackEnd, $stackAsn);
            }
            $position = $stackEnd + 1;
        }

        if (isset($pending)) {
            fwrite($output, pack('JJN', $pending[0] ^ PHP_INT_MIN, $pending[1] ^ PHP_INT_MIN, $pending[2]));
            $count++;
        }

        return $count;
    }
}
