<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2022 LMS Developers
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

$rt_dir = ConfigHelper::getConfig('rt.mail_dir', STORAGE_DIR . DIRECTORY_SEPARATOR . 'rt');

if (isset($_GET['file']) || isset($_GET['cid'])) {
    $ticketId = Utils::positiveInt($_GET['tid'] ?? null);
    $messageId = Utils::positiveInt($_GET['mid'] ?? null);
    if (!$ticketId || !$messageId || !is_string($_GET['file'] ?? $_GET['cid'])) {
        http_response_code(400);
        die;
    }
    if (!$LMS->CheckTicketAccess($ticketId, RT_RIGHT_READ)) {
        access_denied();
    }

    $deletedSql = ConfigHelper::checkPrivilege('helpdesk_advanced_operation')
        ? ''
        : ' AND m.deleted = 0 AND t.deleted = 0';

    if (isset($_GET['file'])) {
        $attach = $DB->GetRow(
            'SELECT a.* FROM rtattachments a
            JOIN rtmessages m ON m.id = a.messageid
            JOIN rttickets t ON t.id = m.ticketid
            WHERE a.messageid = ? AND a.filename = ? AND m.ticketid = ?'
            . $deletedSql,
            array($messageId, $_GET['file'], $ticketId)
        );
    } else {
        $attach = $DB->GetRow(
            'SELECT a.* FROM rtattachments a
            JOIN rtmessages m ON m.id = a.messageid
            JOIN rttickets t ON t.id = m.ticketid
            WHERE a.messageid = ? AND a.cid = ? AND m.ticketid = ?'
            . $deletedSql,
            array($messageId, $_GET['cid'], $ticketId)
        );
    }

    if (!$attach) {
        http_response_code(404);
        die;
    }
    $file = $rt_dir . DIRECTORY_SEPARATOR . sprintf(
        '%06d' . DIRECTORY_SEPARATOR . '%06d' . DIRECTORY_SEPARATOR . '%s',
        $ticketId,
        $messageId,
        $attach['filename']
    );
    Utils::sendAttachment(
        $file,
        $attach['filename'],
        $attach['contenttype'],
        download: isset($_GET['save']),
        thumbnailWidth: Utils::positiveInt($_GET['thumbnail'] ?? null) ?? 0,
        allowMedia: true
    );
    $SESSION->close();
    die;
}

if (!isset($_GET['id'])) {
    $SESSION->redirect_to_history_entry();
}

$message = $LMS->GetMessage($_GET['id']);
if (empty($message)) {
    access_denied();
}

$helpdesk_advanced_operations = ConfigHelper::checkPrivilege('helpdesk_advanced_operation');
if (!$helpdesk_advanced_operations && !empty($message['deleted'])) {
    access_denied();
}

if (!$LMS->CheckTicketAccess($message['ticketid'], RT_RIGHT_READ)) {
    access_denied();
}

if (!$helpdesk_advanced_operations
    && $DB->GetOne('SELECT deleted FROM rttickets WHERE id = ?', array($message['ticketid']))) {
    access_denied();
}

if ($message['userid']) {
    $message['username'] = $LMS->GetUserName($message['userid']);
}

if ($message['deluserid']) {
    $message['delusername'] = $LMS->GetUserName($message['deluserid']);
}

if ($message['customerid']) {
    $message['customername'] = $LMS->GetCustomerName($message['customerid']);
}

if (!empty($message['attachments']) && count($message['attachments'])) {
    foreach ($message['attachments'] as $key => $val) {
        [$size, $unit] = setunits(@filesize($rt_dir . DIRECTORY_SEPARATOR
            . sprintf('%06d' . DIRECTORY_SEPARATOR . '%06d' . DIRECTORY_SEPARATOR . '%s', $message['ticketid'], $message['id'], $val['filename'])));
        $message['attachments'][$key]['size'] = $size;
        $message['attachments'][$key]['unit'] = $unit;
    }
}
if ($message['inreplyto']) {
    $reply = $LMS->GetMessage($message['inreplyto']);
    $message['inreplytoid'] = $reply['subject'];
}

if (!$message['customerid'] && !$message['userid'] && !$message['mailfrom'] && !$message['phonefrom']) {
    $message['requestor'] = $DB->GetOne('SELECT requestor FROM rttickets WHERE id=?', array($message['ticketid']));
}

$layout['pagetitle'] = trans('Ticket Review');

$SESSION->add_history_entry();

$SMARTY->assign('message', $message);
$SMARTY->display('rt/rtmessageview.html');
