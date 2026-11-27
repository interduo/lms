<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2026 LMS Developers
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
 */

$this->BeginTrans();

// Normalize empty strings to NULL before unique index
$this->Execute("UPDATE customers SET tv_cust_number = NULL WHERE tv_cust_number = ''");

// Resolve duplicate tv_cust_number values (keep lowest customer id)
$dupes = $this->GetAll(
    "SELECT tv_cust_number, MIN(id) AS keep_id
    FROM customers
    WHERE tv_cust_number IS NOT NULL
    GROUP BY tv_cust_number
    HAVING COUNT(*) > 1"
);
if (!empty($dupes)) {
    foreach ($dupes as $dupe) {
        $this->Execute(
            "UPDATE customers SET tv_cust_number = NULL WHERE tv_cust_number = ? AND id <> ?",
            array($dupe['tv_cust_number'], $dupe['keep_id'])
        );
    }
}

if (!$this->ResourceExists('customers_tv_cust_number_uk', LMSDB::RESOURCE_TYPE_INDEX)) {
    $this->Execute("CREATE UNIQUE INDEX customers_tv_cust_number_uk ON customers (tv_cust_number)");
}

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", array('2026112710', 'dbversion_LMSJamboxPlugin'));

$this->CommitTrans();
