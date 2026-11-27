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

/**
 * Minimal file cache compatible with the Zend_Cache call sites used by LMSTV.
 */
class JamboxFileCache
{
    public const CLEANING_MODE_ALL = 'all';
    public const CLEANING_MODE_MATCHING_ANY_TAG = 'matchingAnyTag';

    private $cache_dir;
    private $lifetime;

    public function __construct($cache_dir, $lifetime = 472000)
    {
        $this->cache_dir = rtrim($cache_dir, '/\\');
        $this->lifetime = (int) $lifetime;
        if (!is_dir($this->cache_dir)) {
            @mkdir($this->cache_dir, 0770, true);
        }
    }

    public function load($id)
    {
        $file = $this->filePath($id);
        if (!is_file($file)) {
            return false;
        }
        $payload = @unserialize(file_get_contents($file));
        if (!is_array($payload) || !array_key_exists('data', $payload) || !isset($payload['expire'])) {
            @unlink($file);
            return false;
        }
        if ($payload['expire'] > 0 && $payload['expire'] < time()) {
            @unlink($file);
            $this->removeIdFromTags($id, $payload['tags'] ?? array());
            return false;
        }
        return $payload['data'];
    }

    public function save($data, $id, array $tags = array())
    {
        $payload = array(
            'expire' => $this->lifetime > 0 ? time() + $this->lifetime : 0,
            'tags' => array_values($tags),
            'data' => $data,
        );
        if (file_put_contents($this->filePath($id), serialize($payload), LOCK_EX) === false) {
            return false;
        }
        foreach ($tags as $tag) {
            $tag_file = $this->tagPath($tag);
            $ids = array();
            if (is_file($tag_file)) {
                $ids = @unserialize(file_get_contents($tag_file));
                if (!is_array($ids)) {
                    $ids = array();
                }
            }
            $ids[$id] = true;
            file_put_contents($tag_file, serialize($ids), LOCK_EX);
        }
        return true;
    }

    public function clean($mode = self::CLEANING_MODE_ALL, array $tags = array())
    {
        if ($mode === self::CLEANING_MODE_ALL) {
            foreach (glob($this->cache_dir . DIRECTORY_SEPARATOR . 'jambox_*') ?: array() as $file) {
                @unlink($file);
            }
            return true;
        }

        if ($mode === self::CLEANING_MODE_MATCHING_ANY_TAG) {
            $ids = array();
            foreach ($tags as $tag) {
                $tag_file = $this->tagPath($tag);
                if (!is_file($tag_file)) {
                    continue;
                }
                $tag_ids = @unserialize(file_get_contents($tag_file));
                if (is_array($tag_ids)) {
                    $ids = array_merge($ids, array_keys($tag_ids));
                }
                @unlink($tag_file);
            }
            foreach (array_unique($ids) as $id) {
                @unlink($this->filePath($id));
            }
            return true;
        }

        return false;
    }

    private function filePath($id)
    {
        return $this->cache_dir . DIRECTORY_SEPARATOR . 'jambox_data_' . $this->safe($id);
    }

    private function tagPath($tag)
    {
        return $this->cache_dir . DIRECTORY_SEPARATOR . 'jambox_tag_' . $this->safe($tag);
    }

    private function safe($value)
    {
        return preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $value);
    }

    private function removeIdFromTags($id, array $tags)
    {
        foreach ($tags as $tag) {
            $tag_file = $this->tagPath($tag);
            if (!is_file($tag_file)) {
                continue;
            }
            $ids = @unserialize(file_get_contents($tag_file));
            if (!is_array($ids) || !isset($ids[$id])) {
                continue;
            }
            unset($ids[$id]);
            if (empty($ids)) {
                @unlink($tag_file);
            } else {
                file_put_contents($tag_file, serialize($ids), LOCK_EX);
            }
        }
    }
}
