<?php
// Run: php -d zend.assertions=1 -d assert.exception=1 tests/validate_test.php
require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/declaration.php';

$ok = [
    'applicant_name' => 'राम', 'applicant_address' => 'पुणे', 'application_date' => '2026-12-14', 'title' => 'श्री',
    'relation' => 'वडील', 'birth_place' => 'ससून', 'child_name_mr' => 'आर्या', 'child_name_en' => 'arya',
    'birth_date' => '2026-12-01', 'birth_date_words' => 'एक डिसेंबर', 'mother_name_mr' => 'सीता', 'mother_name_en' => 'sita',
    'mother_aadhaar' => '1234 5678 9012', 'father_name_mr' => 'राम', 'father_name_en' => 'ram', 'father_aadhaar' => '',
    'address_at_birth' => 'पुणे', 'permanent_address' => 'पुणे',
];
[$d, $err] = validate($ok);
assert($err === [], 'valid input passes');
assert($d['child_name_en'] === 'ARYA', 'english names uppercased');
assert($d['mother_aadhaar'] === '123456789012' && $d['father_aadhaar'] === null, 'aadhaar normalised');

[, $err] = validate(['mother_aadhaar' => '123'] + $ok);
assert(isset($err['mother_aadhaar']), 'short aadhaar rejected');
[, $err] = validate(['child_name_mr' => ' '] + $ok);
assert(isset($err['child_name_mr']), 'required field enforced');
[, $err] = validate(['title' => 'X'] + $ok);
assert(isset($err['title']), 'bad title rejected');

db()->query('SELECT 1 FROM declarations LIMIT 1');
echo "OK\n";
