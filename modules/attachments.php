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

check_file_uploads();

if (isset($_GET['id'])) {
    $containerId = Utils::positiveInt($_GET['id']);
}

$attachmentresourceid = $_GET['resourceid'] ?? $attachmentresourceid ?? null;
if (isset($attachmentresourceid) && (!is_scalar($attachmentresourceid) || !ctype_digit((string) $attachmentresourceid))) {
    http_response_code(400);
    die;
}

if (isset($_GET['type'])) {
    $containerType = $_GET['type'];
    if (!is_string($containerType) || !preg_match('/^[a-z0-9_]+$/D', $containerType)) {
        http_response_code(400);
        die;
    }
}

$containerType = $containerType ?? null;
$containerId = $containerId ?? null;

if ((string) $containerType !== ''
    && (!isset(FILE_CONTAINER_TYPE_PRIVILEGES[$containerType])
        || !ConfigHelper::checkPrivilege(FILE_CONTAINER_TYPE_PRIVILEGES[$containerType]))) {
    access_denied();
}

if (isset($_GET['attachmentaction'])) {
    if (!$containerId || !is_string($_GET['attachmentaction'])) {
        http_response_code(400);
        die;
    }
    switch ($_GET['attachmentaction']) {
        case 'updatecontainer':
            if (!$LMS->checkFileContainerPermission($containerType, $containerId)) {
                access_denied();
            }
            if (!is_string($_POST['description'] ?? null)) {
                http_response_code(400);
                die;
            }

            header('Content-Type: application/json');
            if ($LMS->UpdateFileContainer(array(
                    'id' => $containerId,
                    'description' => $_POST['description'],
                ))) {
                die('[]');
            } else {
                die(json_encode(array(
                    'error' => trans('Cannot update file container description!'),
                )));
            }
            break;
        case 'deletecontainer':
            if (!$LMS->checkFileContainerPermission($containerType, $containerId)) {
                access_denied();
            }

            $LMS->DeleteFileContainer($containerId);
            break;
        case 'viewfile':
            $fileId = Utils::positiveInt($_GET['fileid'] ?? null);
            if (!$fileId) {
                http_response_code(400);
                die;
            }
            if (!$LMS->checkFileContainerPermission($containerType, $containerId, $fileId)) {
                access_denied();
            }

            $file = $LMS->GetFile($fileId);
            if (empty($file)) {
                http_response_code(404);
                die;
            }

            $download = isset($_GET['save']);
            if (!$download && ($_GET['preview-type'] ?? '') === 'office'
                && ConfigHelper::getConfig('documents.office2pdf_command', '', true)
                && is_file($file['filepath']) && is_readable($file['filepath'])
                && function_exists('mime_content_type')) {
                $doctype = Utils::docTypeByMimeType($file['contenttype']);
                if ($doctype && $doctype !== 'htm'
                    && Utils::docTypeByMimeType(mime_content_type($file['filepath'])) === $doctype) {
                    $pdf = Utils::office2pdf(array(
                        'content' => file_get_contents($file['filepath']),
                        'subject' => trans('Document'),
                        'doctype' => $doctype,
                        'dest' => 'S',
                    ));
                    if (is_string($pdf) && str_starts_with($pdf, '%PDF-')) {
                        header('Content-Type: application/pdf');
                        header('Cache-Control: private, no-store');
                        header(Utils::contentDisposition(pathinfo($file['filename'], PATHINFO_FILENAME) . '.pdf', true));
                        die($pdf);
                    }
                }
            }

            Utils::sendAttachment(
                $file['filepath'],
                $file['filename'],
                $file['contenttype'],
                $download,
                thumbnailWidth: Utils::positiveInt($_GET['thumbnail'] ?? null) ?? 0,
                allowMedia: true
            );
            die;

        case 'downloadzippedcontainer':
            if (!$LMS->checkFileContainerPermission($containerType, $containerId)) {
                access_denied();
            }

            $LMS->GetZippedFileContainer($containerId);
            die;
            break;
    }
    if (!empty($_GET['restore']) && isset($attachmentresourceid)) {
        $SESSION->redirect('?' . $SESSION->remove_history_entry() . '&restore=1&resourceid=' . $attachmentresourceid);
    } else {
        $SESSION->redirect_to_history_entry();
    }
}

if (!isset($attachmentresourceid)) {
    http_response_code(400);
    die;
}

if (isset($_POST['upload'])) {
    $uploaded_attachmenttype = $_POST['upload']['attachmenttype'] ?? null;
    if (!is_string($uploaded_attachmenttype)
        || !isset(FILE_CONTAINER_TYPE_PRIVILEGES[$uploaded_attachmenttype])
        || !ConfigHelper::checkPrivilege(FILE_CONTAINER_TYPE_PRIVILEGES[$uploaded_attachmenttype])) {
        access_denied();
    }
    $files = 'files-' . $uploaded_attachmenttype;
    $result = handle_file_uploads($files, $error);
    extract($result);
    $SMARTY->assign('fileupload', $fileupload);

    $upload = $_POST['upload'];

    header('Content-Type: application/json');

    if (!$error) {
        $files = $result[$files];
        if (!empty($files)) {
            foreach ($files as &$file) {
                $file['name'] = $tmppath . DIRECTORY_SEPARATOR . $file['name'];
            }
            unset($file);
            $LMS->AddFileContainer(array(
                'description' => $upload['description'],
                'files' => $files,
                'type' => $uploaded_attachmenttype,
                'resourceid' => $attachmentresourceid,
            ));
        }

        // deletes uploaded files
        if (!empty($files)) {
            rrmdir($tmppath);
        }

        if (!empty($upload['restore'])) {
            die(json_encode(array('url' => '?' . $SESSION->remove_history_entry() . '&restore=1&resourceid=' . $attachmentresourceid)));
        } else {
            die(json_encode(array('url' => '?' . $SESSION->remove_history_entry())));
        }
    }

    die('{}');
}

$SESSION->add_history_entry();
