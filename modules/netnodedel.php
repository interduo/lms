<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

$id = intval($_GET['id']);
$ownerId = $DB->GetOne('SELECT ownerid FROM netnodes WHERE id = ?', array($id));
if (!empty($ownerId) && !$LMS->checkUserCustomerPermission($ownerId)) {
    access_denied();
}

if ($api) {
    if (!$LMS->NetNodeExists($id)) {
        $SESSION->close();
        die;
    }
} elseif (!$LMS->NetNodeExists($id)) {
    $SESSION->redirect('?m=netnodelist');
}

if ($DB->BeginTrans() === false) {
    die(trans('Database errors occurred!'));
}
$attachmentCleanup = [];

$result = $LMS->NetNodeDelete($id, $attachmentCleanup);

$LMS->CleanupProjects();

if ($DB->CommitTrans() !== false) {
    $LMS->CleanupAttachments($attachmentCleanup);
} else {
    $DB->RollbackTrans();
    $result = false;
}

if ($api) {
    if ($result) {
        header('Content-Type: application/json');
        echo json_encode(array('id' => $id));
    }
    $SESSION->close();
    die;
} else {
    $SESSION->redirect('?m=netnodelist');
}
