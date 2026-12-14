<?php
// TMC birth/death certificate application: fields, validation, storage.
const CERT_LIMITS = [
    'serial_no' => 30, 'r_no' => 4, 'applicant_name' => 100, 'applicant_address' => 200,
    'birth_place' => 100, 'child_name' => 100, 'parents_name' => 150, 'birth_address' => 150, 'birth_permanent_address' => 200, 'birth_reason' => 100,
    'death_place' => 100, 'deceased_name' => 100, 'relative_name' => 150, 'death_address' => 150, 'death_permanent_address' => 200, 'death_reason' => 100,
];
const CERT_DATES = ['application_date', 'birth_date', 'death_date'];
const CERT_CHOICES = ['child_gender' => ['मुलगा', 'मुलगी'], 'deceased_gender' => ['स्त्री', 'पुरुष']];
const CERT_FIELDS = [
    'serial_no', 'r_no', 'applicant_name', 'applicant_address', 'application_date',
    'birth_date', 'birth_place', 'child_gender', 'child_name', 'parents_name', 'birth_address', 'birth_permanent_address', 'birth_reason',
    'death_date', 'death_place', 'deceased_name', 'deceased_gender', 'relative_name', 'death_address', 'death_permanent_address', 'death_reason',
];

/** Returns [cleanData, errors]. Empty optional values are stored as NULL. */
function cert_validate(array $in): array
{
    $d = [];
    $err = [];
    foreach (CERT_FIELDS as $f) {
        $v = preg_replace('/\s+/u', ' ', trim((string)($in[$f] ?? '')));
        if (isset(CERT_LIMITS[$f]) && mb_strlen($v) > CERT_LIMITS[$f]) $err[$f] = 'Max ' . CERT_LIMITS[$f] . ' characters';
        if (in_array($f, CERT_DATES, true) && $v !== '' && !DateTime::createFromFormat('!Y-m-d', $v)) $err[$f] = 'Invalid date';
        if (isset(CERT_CHOICES[$f]) && $v !== '' && !in_array($v, CERT_CHOICES[$f], true)) $err[$f] = 'Invalid';
        $d[$f] = $v === '' ? null : $v;
    }
    if ($d['r_no'] !== null && !ctype_digit($d['r_no'])) $err['r_no'] = 'Digits only';
    foreach (['applicant_name', 'application_date'] as $f) if ($d[$f] === null) $err[$f] = 'Required';
    return [$d, $err];
}

function cert_find(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM certificate_applications WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

function cert_save(array $d, int $id = 0): int
{
    if ($id) {
        db()->prepare('UPDATE certificate_applications SET ' . implode(', ', array_map(fn($c) => "$c = :$c", CERT_FIELDS)) . ' WHERE id = :id')->execute($d + ['id' => $id]);
        return $id;
    }
    db()->prepare('INSERT INTO certificate_applications (' . implode(', ', CERT_FIELDS) . ') VALUES (:' . implode(', :', CERT_FIELDS) . ')')->execute($d);
    return (int)db()->lastInsertId();
}
