<?php

// Run with php tests/helpdesk-timetable-permissions.php (requires pdo_sqlite).
if (PHP_SAPI !== 'cli') {
    exit;
}

function trans($text)
{
    return $text;
}

function checkResult($expected, $actual, $scenario)
{
    if ($expected !== $actual) {
        throw new RuntimeException($scenario . ' expected ' . json_encode($expected) . ', got ' . json_encode($actual));
    }
}

require __DIR__ . '/../lib/Auth.class.php';
require __DIR__ . '/../lib/LMS.class.php';
require __DIR__ . '/../userpanel/lib/ULMS.class.php';
foreach (['ConfigContainer', 'ConfigSection', 'ConfigVariable', 'LMSConfig', 'ConfigHelper'] as $class) {
    require __DIR__ . '/../lib/LMSConfig/' . $class . '.php';
}
require __DIR__ . '/../lib/LMSManagers/LMSManager.php';
foreach (['LMSHelpdeskManager', 'LMSEventManager'] as $class) {
    require __DIR__ . '/../lib/LMSManagers/' . $class . 'Interface.php';
    require __DIR__ . '/../lib/LMSManagers/' . $class . '.php';
}

date_default_timezone_set('UTC');
$user = (object) ['id' => 7];
(new ReflectionProperty(Auth::class, 'auth'))->setValue(null, $user);
$config = new ConfigContainer();
(new ReflectionProperty(LMSConfig::class, 'config'))->setValue(null, $config);
$config->addSection($rt = new ConfigSection('rt'));
$config->addSection($timetable = new ConfigSection('timetable'));
require __DIR__ . '/../lib/definitions.php';

$db = new class ('sqlite::memory:') extends PDO {
    public function GetAll($sql, $args)
    {
        $statement = $this->prepare($sql);
        $statement->execute($args);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function GetOne($sql, $args)
    {
        $row = $this->GetRow($sql, $args);
        return $row ? reset($row) : null;
    }

    public function GetRow($sql, $args)
    {
        return $this->GetAll($sql, $args)[0] ?? null;
    }

    public function GetAllByKey($sql, $key, $args)
    {
        return array_column($this->GetAll($sql, $args), null, $key);
    }

    public function Concat(...$fields)
    {
        return implode(' || ', $fields);
    }

    public function GroupConcat($field, $separator)
    {
        return 'GROUP_CONCAT(' . $field . ', ' . $this->quote($separator) . ')';
    }
};

$helpdesk = new LMSHelpdeskManager();
$events = new LMSEventManager();
$connection = new ReflectionProperty(LMSManager::class, 'db');
$connection->setValue($helpdesk, $db);
$connection->setValue($events, $db);
$panel = (new ReflectionClass(ULMS::class))->newInstanceWithoutConstructor();
$panel->DB = $db;

$db->exec("
    CREATE TABLE vusers (id INTEGER, name TEXT, access INTEGER, deleted INTEGER, accessfrom INTEGER, accessto INTEGER);
    CREATE TABLE customers (id INTEGER, lastname TEXT, name TEXT);
    CREATE TABLE rtqueues (id INTEGER, name TEXT);
    CREATE TABLE rttickets (id INTEGER, queueid INTEGER, owner INTEGER, verifierid INTEGER, deleted INTEGER,
        customerid INTEGER, requestor TEXT DEFAULT '<test@example.invalid>', state INTEGER DEFAULT 0, cause INTEGER,
        source INTEGER, priority INTEGER, createtime INTEGER, resolvetime INTEGER, subject TEXT);
    CREATE TABLE rtrights (queueid INTEGER, userid INTEGER, rights INTEGER);
    CREATE TABLE rtcategories (id INTEGER, name TEXT);
    CREATE TABLE rtticketcategories (ticketid INTEGER, categoryid INTEGER);
    CREATE TABLE rtcategoryusers (userid INTEGER, categoryid INTEGER);
    INSERT INTO rttickets (id, queueid, owner, verifierid, deleted) VALUES
        (1, 10, 8, NULL, 0), (2, 10, 8, NULL, 0), (3, 10, NULL, NULL, 0),
        (4, 20, 7, NULL, 0), (5, 20, NULL, 7, 0), (6, 30, 7, NULL, 0), (7, 10, 8, NULL, 1);
    INSERT INTO rtrights VALUES (10, 7, 3), (10, 8, 5), (30, 7, 0);
    INSERT INTO rtticketcategories VALUES (1, 100), (2, 200), (4, 100), (5, 100), (6, 100);
    INSERT INTO rtcategoryusers VALUES (7, 100), (8, 200);
");

checkResult(true, $helpdesk->CheckTicketAccess(1, RT_RIGHT_WRITE), 'Queue write');
checkResult(false, $helpdesk->CheckTicketAccess(1, RT_RIGHT_DELETE), 'Queue delete');
checkResult(false, $helpdesk->CheckTicketAccess(2, RT_RIGHT_READ), 'Different category');
checkResult(false, $helpdesk->CheckTicketAccess(3, RT_RIGHT_READ), 'No category');
$rt->addVariable(new ConfigVariable('allow_empty_categories', true));
checkResult(true, $helpdesk->CheckTicketAccess(3, RT_RIGHT_READ), 'Allow uncategorized');
checkResult(false, $helpdesk->CheckTicketAccess(2, RT_RIGHT_READ), 'Category still required');
checkResult(false, $helpdesk->CheckTicketAccess(4, RT_RIGHT_READ), 'No queue rights');
$rt->addVariable(new ConfigVariable('additional_user_permission_checks', true));
checkResult(true, $helpdesk->CheckTicketAccess(4, RT_RIGHT_READ), 'Ticket owner');
checkResult(true, $helpdesk->CheckTicketAccess(5, RT_RIGHT_READ), 'Ticket verifier');
checkResult(false, $helpdesk->CheckTicketAccess(6, RT_RIGHT_READ), 'Explicit zero overrides ownership');
$rt->addVariable(new ConfigVariable('category_privileges', false));
checkResult(true, $helpdesk->CheckTicketAccess(2, RT_RIGHT_READ), 'Queue rights without categories');
checkResult(false, $helpdesk->CheckTicketAccess(6, RT_RIGHT_READ), 'Explicit zero without categories');
$user->id = 8;
checkResult(true, $helpdesk->CheckTicketAccess(2, RT_RIGHT_DELETE), 'Second user delete');
checkResult(false, $helpdesk->CheckTicketAccess(2, RT_RIGHT_WRITE), 'Second user write');
$user->id = 7;

$db->exec("
    CREATE TABLE rtmessages (id INTEGER, ticketid INTEGER, type INTEGER, deleted INTEGER, subject TEXT,
        body TEXT, mailfrom TEXT, createtime INTEGER, userid INTEGER, customerid INTEGER, contenttype TEXT);
    CREATE TABLE rtattachments (messageid INTEGER, filename TEXT, contenttype TEXT, cid TEXT);
    INSERT INTO rtmessages (id, ticketid, type, deleted) VALUES
        (11, 1, 0, 0), (12, 1, 1, 0), (13, 1, 0, 1), (14, 2, 0, 0), (15, 1, 8, 0);
    INSERT INTO rtattachments VALUES (11, 'public.txt', 'text/plain', NULL), (12, 'internal.txt', 'text/plain', NULL);
");
checkResult(null, $panel->GetTicketContents(7), 'Deleted ticket');
$messages = $panel->GetTicketContents(1)['messages'];
checkResult([11], array_column($messages, 'id'), 'Only visible regular messages from this ticket');
checkResult(['public.txt'], array_column($messages[0]['attachments'], 'filename'), 'Visible attachments');

// All four events are on 2025-01-01 UTC. Event 3 is assigned to user 7 but owned by user 8.
$db->exec('
    CREATE TABLE events (id INTEGER, userid INTEGER, private INTEGER, begintime INTEGER, date INTEGER DEFAULT 1735689600,
        enddate INTEGER DEFAULT 0, endtime INTEGER, title TEXT, note TEXT, description TEXT, customerid INTEGER,
        closed INTEGER, type INTEGER, netnodeid INTEGER, closeddate INTEGER, address_id INTEGER, nodeid INTEGER,
        ticketid INTEGER, netdevid INTEGER, divisionid INTEGER);
    CREATE TABLE eventassignments (eventid INTEGER, userid INTEGER);
    CREATE TABLE vaddresses (id INTEGER, location TEXT, address TEXT);
    CREATE TABLE vnodes (id INTEGER, location TEXT);
    CREATE TABLE customerview (id INTEGER, lastname TEXT, name TEXT, city TEXT, address TEXT);
    CREATE TABLE netnodes (id INTEGER, name TEXT, address_id INTEGER);
    CREATE TABLE netdevices (id INTEGER, name TEXT);
    CREATE TABLE divisions (id INTEGER, name TEXT, shortname TEXT, label TEXT);
    CREATE TABLE customercontacts (customerid INTEGER, contact TEXT, type INTEGER);
    INSERT INTO events (id, userid, private, begintime) VALUES (1, 8, 0, 1), (2, 7, 1, 2), (3, 8, 1, 3), (4, 8, 1, 4);
    INSERT INTO eventassignments VALUES (2, 8), (3, 7), (4, 8);
');

$range = ['year' => 2025, 'month' => 1, 'day' => 1, 'forward' => 1];
foreach ([false, true] as $includeAssigned) {
    $timetable->addVariable(new ConfigVariable('use_event_assignments_for_privacy_flag', $includeAssigned));
    $visible = $includeAssigned ? [1, 2, 3] : [1, 2];
    foreach ([
        [[], $visible],
        [['privacy' => 0], $visible],
        [['privacy' => 1], [1]],
        [['privacy' => 2], $includeAssigned ? [2, 3] : [2]],
        [['privacy' => 99], $visible],
        [['userid' => 8], [2]],
    ] as [$filter, $expected]) {
        $params = $filter + $range;
        $scenario = json_encode([$filter, $includeAssigned]);
        checkResult($expected, array_column($events->GetEventList($params), 'id'), 'List ' . $scenario);
        checkResult(count($expected), (int) $events->GetEventList($params + ['count' => true]), 'Count ' . $scenario);
    }
}

echo "Helpdesk and timetable permission tests passed\n";
