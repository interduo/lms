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

// Keep lowest local id on duplicate SGT beid values before unique index
$dupes = $this->GetAll(
    "SELECT beid, MIN(id) AS keep_id
    FROM tv_billingevent
    GROUP BY beid
    HAVING COUNT(*) > 1"
);
if (!empty($dupes)) {
    foreach ($dupes as $dupe) {
        $this->Execute(
            "DELETE FROM tv_billingevent WHERE beid = ? AND id <> ?",
            array($dupe['beid'], $dupe['keep_id'])
        );
    }
}

if (!$this->ResourceExists('tv_billingevent_beid_uk', LMSDB::RESOURCE_TYPE_INDEX)) {
    $this->Execute("CREATE UNIQUE INDEX tv_billingevent_beid_uk ON tv_billingevent (beid)");
}

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", array('2026112711', 'dbversion_LMSJamboxPlugin'));

$this->CommitTrans();
