<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

// Standalone regression test: php tests/security/phpui-csrf.php
require_once __DIR__ . '/../../lib/Session.class.php';

$reflection = new ReflectionClass('Session');
$SESSION = $reflection->newInstanceWithoutConstructor();
$SESSION->SID = str_repeat('a', 64);
$token = $SESSION->getPostToken();
if (!is_string($token) || strlen($token) !== 64 || $token === $SESSION->SID) {
    throw new RuntimeException('Unexpected CSRF token');
}

$module = $argv[1] ?? '';
if ($module === '') {
    $cases = array(
        array('valid POST', 'POST', array('csrf_token' => $token), true),
        array('GET', 'GET', array('csrf_token' => $token), false),
        array('missing token', 'POST', array(), false),
        array('array token', 'POST', array('csrf_token' => array($token)), false),
        array('wrong token', 'POST', array('csrf_token' => str_repeat('0', 64)), false),
        array('PUT', 'PUT', array('csrf_token' => $token), false),
    );
    foreach ($cases as $case) {
        list($label, $method, $post, $expected) = $case;
        $_SERVER['REQUEST_METHOD'] = $method;
        $_POST = $post;
        if ($SESSION->validatePostToken() !== $expected) {
            throw new RuntimeException('Failed case: ' . $label);
        }
    }
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_POST = array('csrf_token' => $token);
    $SESSION->SID = str_repeat('b', 64);
    if ($SESSION->validatePostToken() || $SESSION->getPostToken() === $token) {
        throw new RuntimeException('Token survived session identifier change');
    }
    $SESSION->SID = null;
    if ($SESSION->getPostToken() !== null || $SESSION->validatePostToken()) {
        throw new RuntimeException('Token accepted without a session');
    }
    echo "OK: PHPUI CSRF token regression cases\n";
    exit;
}

$method = $argv[2] ?? '';
$modules = array('nodedel', 'nodesession', 'nodewarn', 'nodewarn-bulk', 'nodewarn-template', 'nodewarn-owner');
if (!in_array($module, $modules, true) || !in_array($method, array('GET', 'POST'), true)) {
    throw new RuntimeException('Invalid test case');
}
$_SERVER['REQUEST_METHOD'] = $method;
$_GET = array('id' => 1, 'action' => 'disconnect');
$_POST = array();
if ($module === 'nodewarn-owner') {
    $_GET = array('ownerid' => 1);
} elseif ($module === 'nodewarn-bulk') {
    $_GET = array();
    $_POST = array('marks' => array(1));
} elseif ($module === 'nodewarn-template') {
    $_GET = array();
    $_POST = array('setwarnings' => array('mnodeid' => array(1)));
}
$expectedStatus = $method === 'POST' ? 403 : 405;
$LMS = new class {
    public function __call($method, $arguments)
    {
        throw new RuntimeException('Module executed before CSRF validation: ' . $method);
    }
};
register_shutdown_function(function () use ($module, $method, $expectedStatus) {
    if (http_response_code() !== $expectedStatus || error_get_last() !== null) {
        fwrite(STDERR, 'FAIL: ' . $module . ' ' . $method . "\n");
        exit(1);
    }
    echo 'OK: ' . $module . ' ' . $method . ' rejected with ' . $expectedStatus . "\n";
});

$path = strpos($module, 'nodewarn-') === 0 ? 'nodewarn' : $module;
require __DIR__ . '/../../modules/' . $path . '.php';
