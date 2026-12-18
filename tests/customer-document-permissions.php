<?php

// Run with php tests/customer-document-permissions.php (requires pdo_sqlite).
if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/../lib/Auth.class.php';
require __DIR__ . '/../lib/LMSManagers/LMSManager.php';
require __DIR__ . '/../lib/LMSManagers/LMSCustomerManagerInterface.php';
require __DIR__ . '/../lib/LMSManagers/LMSCustomerManager.php';
require __DIR__ . '/../lib/LMSManagers/LMSDocumentManagerInterface.php';
require __DIR__ . '/../lib/LMSManagers/LMSDocumentManager.php';

$db = new class ('sqlite::memory:') extends PDO {
    public function GetOne($sql, $params)
    {
        $statement = $this->prepare($sql);
        $statement->execute($params);
        return $statement->fetchColumn();
    }
};

$db->exec('
    CREATE TABLE customers (id INTEGER PRIMARY KEY, divisionid INTEGER);
    CREATE TABLE documents (id INTEGER PRIMARY KEY, divisionid INTEGER, customerid INTEGER);
    CREATE TABLE userdivisions (userid INTEGER, divisionid INTEGER);
    CREATE TABLE excludedgroups (id INTEGER PRIMARY KEY, userid INTEGER, customergroupid INTEGER);
    CREATE TABLE vcustomerassignments (customerid INTEGER, customergroupid INTEGER);

    INSERT INTO customers VALUES (1, 10), (2, 10), (3, 20);
    INSERT INTO documents VALUES (101, 10, 1), (102, 10, 2), (103, 20, 1);
    INSERT INTO userdivisions VALUES (7, 10), (8, 10), (9, 20);
    INSERT INTO excludedgroups VALUES (1, 7, 30), (2, 7, 40), (3, 8, 50);
    INSERT INTO vcustomerassignments VALUES (1, 50), (2, 40), (2, 50);
');

$customers = new LMSCustomerManager();
$documents = new LMSDocumentManager();
$connection = new ReflectionProperty(LMSManager::class, 'db');
$connection->setValue($customers, $db);
$connection->setValue($documents, $db);
$auth = new ReflectionProperty(Auth::class, 'auth');

foreach ([
    // User, customer, document, allowed. The document's own division determines access.
    [7, '1', '101', true],
    [7, 2, 102, false],
    [7, 3, 103, false],
    [8, 1, 101, false],
    [9, 3, 103, true],
    [9, 1, 101, false],
    [10, 1, 101, false],
    [null, 1, 101, false],
    [0, 1, 101, false],
    [7, 99, 199, false],
    [7, '1x', '101x', false],
] as [$userId, $customerId, $docId, $expected]) {
    $auth->setValue(null, $userId === null ? null : (object) ['id' => $userId]);
    if ($customers->checkUserCustomerPermission($customerId) !== $expected) {
        throw new RuntimeException("Unexpected access to customer $customerId for user $userId");
    }
    if ($documents->checkUserDocumentPermission($docId) !== $expected) {
        throw new RuntimeException("Unexpected access to document $docId for user $userId");
    }
}

echo "Customer and document permission tests passed\n";
