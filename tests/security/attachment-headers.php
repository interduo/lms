<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../../lib/Utils.php';
require_once __DIR__ . '/../../userpanel/lib/Userpanel.class.php';

function checkAttachment($actual, $expected)
{
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected result: ' . var_export($actual, true));
    }
}

checkAttachment(Utils::positiveInt('42'), 42);
checkAttachment(Utils::positiveInt(42), 42);
checkAttachment(Utils::docTypeByMimeType('text/rtf'), 'rtf');
checkAttachment(Utils::docTypeByMimeType('application/rtf'), 'rtf');
checkAttachment(Utils::docTypeByMimeType('application/vnd.ms-excel'), 'xls');
foreach ([null, false, true, [], ['42'], '0', '-1', '1.5', '12a', '1e3', PHP_INT_MAX . '0'] as $value) {
    checkAttachment(Utils::positiveInt($value), null);
}

checkAttachment(
    Utils::contentDisposition('notes-1.txt'),
    "Content-Disposition: attachment; filename=\"notes-1.txt\"; filename*=UTF-8''notes-1.txt"
);
checkAttachment(
    Utils::contentDisposition('C++ Łódź.pdf', true),
    "Content-Disposition: inline; filename=\"C_______d__.pdf\"; filename*=UTF-8''C%2B%2B%20%C5%81%C3%B3d%C5%BA.pdf"
);
checkAttachment(
    Utils::contentDisposition("a/b\\c\"\r\n.txt"),
    "Content-Disposition: attachment; filename=\"a_b_c___.txt\"; filename*=UTF-8''a_b_c%22__.txt"
);
checkAttachment(
    Utils::contentDisposition(' .. '),
    "Content-Disposition: attachment; filename=\"download\"; filename*=UTF-8''download"
);

$path = tempnam(sys_get_temp_dir(), 'lms-attachment-');
try {
    $text = "A plain text attachment.\n";
    file_put_contents($path, $text);
    checkAttachment(
        Utils::attachmentPreviewType($path, 'Text/Plain; charset=UTF-8'),
        function_exists('mime_content_type') ? 'text/plain' : null
    );
    foreach ([null, 'application/pdf', 'text/html', 'image/png', 'video/mp4'] as $type) {
        checkAttachment(Utils::attachmentPreviewType($path, $type, true), null);
    }
    ob_start();
    USERPANEL::sendAttachment($path, 'tekst.txt', 'text/plain', true);
    checkAttachment(ob_get_clean(), $text);
} finally {
    unlink($path);
}

Utils::sendAttachment($path, 'tekst.txt', 'text/plain');
checkAttachment(http_response_code(), 404);
echo "Attachment checks passed.\n";
