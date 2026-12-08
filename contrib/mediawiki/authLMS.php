<?php

/*
Instalacja polega na dodaniu do pliku LocalSettings.php:

$wgLmsLibDir = '/path/to/lms/lib'; // installed LMS library directory
require_once( "$IP/extensions/authLMS/authLMS.php" );
$wgAuth = new authLMS('lms', $wgDBserver, $wgDBtype, $wgDBuser, $wgDBpassword);

Trzeba wiedzieć, że wg. mediawiki login może zawierać tylko litery i cyfry,
więc należy zmienić loginy kont LMSowych, które zawierają inne znaki, np. '_'.
*/

require_once('includes/AuthPlugin.php');

// When installed outside the LMS tree, configure $wgLmsLibDir in LocalSettings.php.
if (!class_exists('Utils', false)) {
    $lmsUtils = ($GLOBALS['wgLmsLibDir'] ?? dirname(__DIR__, 2) . '/lib') . '/Utils.php';
    if (!is_readable($lmsUtils)) {
        throw new RuntimeException('Configure wgLmsLibDir to point to the LMS library directory');
    }
    require_once $lmsUtils;
}

$wgExtensionCredits['other'][] = array(
    'name' => 'LMS Authentication Plugin',
    'author' => 'Marek Siba',
    'description' => 'Plugin autoryzacji, który wymuszna MediaWiki do korzystania z kont LMSowych'
);

class authLMS extends AuthPlugin
{
    private $dbname;
    private $host;
    private $dbtype;
    private $dbuser;
    private $dbpass;

    private $ip = '';
    private $passverified = false;
    private $access = false;
    private $accessfrom = false;
    private $accessto = false;

    public function __construct($dbname, $host = 'localhost', $dbtype = '', $user = '', $password = '')
    {
        $this->dbname = $dbname;
        $this->host = $host;
        $this->dbtype = $dbtype;
        $this->dbuser = $user;
        $this->dbpass = $password;

        // Forwarded addresses must be resolved by a configured trusted proxy or web server.
        $this->ip = Utils::getPeerIp();
    }

    public function userExists($username)
    {
        $username = strtolower($username);
        $db = $this->getDatabase();
        $sql = "SELECT login FROM users where LOWER(login) = " . $db->addQuotes(strtolower($username));
        $res = $db->query($sql);
        $val = $db->fetchObject($res);
        $db->close();
        if (!empty($val)) {
            return true;
        }
        return false;
    }

    public function authenticate($username, $password)
    {
        $username = strtolower($username);
        $db = $this->getDatabase();
        $sql = "SELECT passwd AS password, access, accessfrom, accessto, hosts FROM users WHERE LOWER(login) = " . $db->addQuotes(strtolower($username)) . " AND deleted <> 1";
        $res = $db->query($sql);
        $val = $db->fetchObject($res);
        $db->close();
        if (!empty($val)) {
            $this->passverified = $this->VerifyPassword($val->password, $password);
            $this->hostverified = $this->VerifyHost($val->hosts);
            $this->access = $this->VerifyAccess($val->access);
            $this->accessfrom = $this->VerifyAccessFrom($val->accessfrom);
            $this->accessto = $this->VerifyAccessTo($val->accessto);

            if ($this->passverified && $this->hostverified && $this->access && $this->accessfrom && $this->accessto) {
                return true;
            }
        }
        return false;
    }

    private function VerifyPassword($pass1 = '', $pass2 = '')
    {
        if (empty($pass1)) {
            return false;
        }
        if (crypt($pass2, $pass1) == $pass1) {
            return true;
        }
    }

    private function VerifyHost($hosts = '')
    {
        return $hosts === null || (is_string($hosts) && Utils::isAllowedIP($this->ip, $hosts));
    }

    private function VerifyAccess($access)
    {
        $access = intval($access);
        if (empty($access)) {
            return false;
        } else {
            return true;
        }
    }

    private function VerifyAccessFrom($access)
    {
        $access = intval($access);
        if (empty($access)) {
            return true;
        }
        if ($access < time()) {
            return true;
        }
        if ($access > time()) {
            return false;
        }
    }

    private function VerifyAccessTo($access)
    {
        $access = intval($access);
        if (empty($access)) {
            return true;
        }
        if ($access > time()) {
            return true;
        }
        if ($access < time()) {
            return false;
        }
    }

    public function initUser(&$user, $autocreate = false)
    {
        return $this->updateUser($user);
    }

    public function updateUser(&$user)
    {
        $db = $this->getDatabase();
        $sql = "SELECT id, login, email, name FROM vusers where LOWER(login) = LOWER(" . $db->addQuotes($user->mName) . ")";
        $res = $db->query($sql);
        $val = $db->fetchObject($res);
        $db->close();
        $user->setOption('nickname', $val->name);
        $user->setRealName($val->name);
        $user->setEmail($val->email);
        $user->confirmEmail();
        $user->setOption('enotifwatchlistpages', 1);
        $user->setOption('enotifusertalkpages', 1);
        $user->setOption('enotifminoredits', 1);
        $user->setOption('enotifrevealaddr', 1);
//      $user->addGroup('lms');
        return true;
    }


    public function allowPasswordChange()
    {
        return false;
    }

    public function allowSetLocalPassword()
    {
        return false;
    }

    public function autoCreate()
    {
        return true;
    }

    public function setPassword($user, $password)
    {
        return false;
    }

    public function updateExternalDB($user)
    {
        return false;
    }

    public function canCreateAccounts()
    {
        return false;
    }

    public function addUser($user, $password, $email = '', $realname = '')
    {
        return false;
    }

    public function strict()
    {
        return true;
    }

    public function strictUserAuth($username)
    {
        return true;
    }

    private function getDatabase()
    {
        if (empty($this->dbtype)) {
            return false;
        }
        switch ($this->dbtype) {
            case 'mysql':
                return new DatabaseMysql($this->host, $this->dbuser, $this->dbpass, $this->dbname);
            case 'postgres':
            default:
                return new DatabasePostgres($this->host, $this->dbuser, $this->dbpass, $this->dbname);
        }
        return false;
    }
}
