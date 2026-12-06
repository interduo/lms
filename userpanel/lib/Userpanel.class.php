<?php

/*
 *  LMS version 1.11-git
 *
 *  (C) Copyright 2001-2015 LMS Developers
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

class USERPANEL
{
    private $DB;
    private $SESSION;
    public $MODULES = array();
    private $module_order = null;
    private $callbacks = array();
    private $module_dirs = array();

    public function __construct(&$DB, &$SESSION)
    {
 // ustawia zmienne klasy
        $this->DB = &$DB;
        $this->SESSION = &$SESSION;
        $module_order = ConfigHelper::getConfig('userpanel.module_order', '', true);
        if (strlen($module_order)) {
            $this->module_order = array_flip(explode(',', $module_order));
        }
    }

    public static function sendAttachment($path, $filename, $contentType, $download = false)
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }
        $type = strtolower(trim(explode(';', (string) $contentType, 2)[0]));
        $previewTypes = array('application/pdf', 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'text/plain');
        $inline = !$download && in_array($type, $previewTypes, true)
            && function_exists('mime_content_type') && mime_content_type($path) === $type;
        header('Content-Type: ' . ($inline ? $type : 'application/octet-stream'));
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'");
        header('Cache-Control: private, no-store');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
            . '; filename="' . preg_replace('/[^\w.\-]/', '_', $filename) . '"'
            . "; filename*=UTF-8''" . rawurlencode($filename));
        header('Content-Length: ' . filesize($path));
        readfile($path);
    }

    public function _postinit()
    {
        return true;
    }

    public function setModuleDirectories($module_dirs)
    {
        $this->module_dirs = $module_dirs;
    }

    public function getModuleDirectory($filename)
    {
        foreach ($this->module_dirs as $dir) {
            if (strpos($filename, $dir) === 0) {
                return $dir;
            }
        }
        return null;
    }

    public function AddModule($name = '', $module = '', $tip = '', $prio = 99, $description = '', $submenu = null, $icon = null, $module_dir = null)
    {
        if (isset($prio, $this->module_order[$module])) {
            $prio = $this->module_order[$module];
        }

        if ($name != '') {
            $this->MODULES[$module] = array(
                'name' => $name,
                'tip' => $tip,
                'prio' => $prio,
                'description' => $description,
                'selected' => false,
                'module' => $module,
                'submenu' => $submenu,
                'icon' => $icon,
                'module_dir' => $module_dir ?? USERPANEL_MODULES_DIR,
            );

            if (!function_exists('cmp')) {
                function cmp($a, $b)
                {
                    return isset($a['prio'], $b['prio']) ? $a['prio'] <=> $b['prio'] : (isset($a['prio']) ? -1 : (isset($b['prio']) ? 1 : 0));
                }
            }
            uasort($this->MODULES, 'cmp');

            return true;
        }

        return false;
    }

    public function RemoveModule($module)
    {
        if (!empty($module)) {
            if (isset($this->MODULES[$module])) {
                unset($this->MODULES[$module]);
            }
            if (isset($this->callbacks[$module])) {
                unset($this->callbacks[$module]);
            }
        }
    }

    public function GetCustomerRights($id)
    {
        $result = null;

        $rights = $this->DB->GetAll('SELECT name, module 
					FROM up_rights
					LEFT JOIN up_rights_assignments ON up_rights.id=up_rights_assignments.rightid
					WHERE customerid=?', array($id));

        if (!$rights) {
            $rights = $this->DB->GetAll('SELECT name, module FROM up_rights WHERE setdefault=1');
        }

        if ($rights) {
            foreach ($rights as $right) {
                $result[$right['module']][$right['name']] = true;
            }
        }

        return $result;
    }

    public function registerCallback($module, $callback)
    {
        $this->callbacks[$module] = array(
            'module' => $module,
            'callback' => $callback,
        );
    }

    public function executeCallbacks($smarty)
    {
        $old_m = $_GET['m'];
        $html = '';

        foreach ($this->callbacks as $callback) {
            $_GET['m'] = $callback['module'];
            $html .= call_user_func($callback['callback'], $this->DB, $smarty, $this->MODULES[$callback['module']]['module_dir']);
        }

        $_GET['m'] = $old_m;

        return $html;
    }

    public function getMenuItems()
    {
        return array_filter(
            $this->MODULES,
            function ($module) {
                return isset($module['prio']);
            }
        );
    }

    public function GetLoginHistory(array $params)
    {
        $where = [];
        $args = [];
        if (!empty($params['customerid'])) {
            $where[] = 'h.customerid = ?';
            $args[] = intval($params['customerid']);
        }
        if (!empty($params['result'])) {
            $where[] = 'h.result = ?';
            $args[] = intval($params['result']);
        }
        if (!empty($params['ip'])) {
            $where[] = 'h.ip ?LIKE? ' . $this->DB->Escape('%' . $params['ip'] . '%');
        }
        if (!empty($params['login'])) {
            $where[] = 'h.login ?LIKE? ' . $this->DB->Escape('%' . $params['login'] . '%');
        }
        if (!empty($params['datefrom'])) {
            $where[] = 'h.dt >= ?';
            $args[] = intval($params['datefrom']);
        }
        if (!empty($params['dateto'])) {
            $where[] = 'h.dt < ?';
            $args[] = intval($params['dateto']);
        }
        $where = empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);

        if (!empty($params['count'])) {
            return intval($this->DB->GetOne('SELECT COUNT(*) FROM up_login_history h' . $where, $args));
        }

        $sql = 'SELECT h.*, ' . $this->DB->Concat('c.lastname', "' '", 'c.name') . ' AS customername
            FROM up_login_history h
            LEFT JOIN customers c ON c.id = h.customerid'
            . $where
            . ' ORDER BY h.dt DESC, h.id DESC';
        if (isset($params['limit'])) {
            $sql .= ' LIMIT ' . intval($params['limit']);
            if (!empty($params['offset'])) {
                $sql .= ' OFFSET ' . intval($params['offset']);
            }
        }

        return $this->DB->GetAll($sql, $args);
    }

    public function GetSessions()
    {
        $timeout = intval(ConfigHelper::getConfig('userpanel.timeout', 600)) ?: 600;
        $sessions = $this->DB->GetAll(
            'SELECT s.id, s.customerid, s.ctime, s.mtime, s.atime, s.vdata, '
            . $this->DB->Concat('c.lastname', "' '", 'c.name') . ' AS customername
            FROM up_sessions s
            LEFT JOIN customers c ON c.id = s.customerid
            WHERE s.atime >= ?NOW? - ? OR s.mtime >= ?NOW? - ?
            ORDER BY s.atime DESC',
            [$timeout, $timeout]
        );
        if (!empty($sessions)) {
            foreach ($sessions as &$session) {
                $vdata = unserialize($session['vdata'], ['allowed_classes' => false]);
                $session['ip'] = $vdata['REMOTE_ADDR'] ?? '';
                $session['forwardedfor'] = $vdata['HTTP_X_FORWARDED_FOR'] ?? '';
                $session['useragent'] = $vdata['HTTP_USER_AGENT'] ?? '';
                unset($session['vdata']);
            }
            unset($session);
        }

        return $sessions;
    }

    public function DeleteSession($id)
    {
        if (!preg_match('/^[0-9a-f]+$/', $id)) {
            return;
        }
        $this->DB->Execute('DELETE FROM up_sessions WHERE id = ?', [$id]);
    }
}
