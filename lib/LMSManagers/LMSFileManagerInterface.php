<?php

/*
 *  Copyright (C) LMS Developers
 *
 *  SPDX-License-Identifier: GPL-2.0-only
 *  See LICENSE.md and COPYRIGHTS.md.
 */

interface LMSFileManagerInterface
{
    public function checkFileContainerPermission($containerType, $containerId, $fileId = null);

    public function GetFileContainers($type, $id);

    public function GetFile($id);

    public function GetZippedFileContainer($id);

    public function AcquireAttachmentLocks(): bool;

    public function ReleaseAttachmentLocks();

    public function ScheduleAttachmentCleanup($md5sum, bool $document = false);

    public function CleanupAttachments(array $attachments): void;

    public function AddFileContainer(array $params, bool $transaction = true);

    public function UpdateFileContainer(array $params);

    public function DeleteFileFromContainer($containerId, $fileId);

    public function DeleteFileContainer($id);

    public function DeleteFileContainers($type, $resourceid, ?array &$attachmentCleanup = null);

    public function FileExists($md5sum);
}
