<?php
const FIELDS = [
    'applicant_name', 'applicant_address', 'application_date', 'title', 'relation', 'birth_place',
    'child_name_mr', 'child_name_en', 'birth_date', 'birth_date_words',
    'mother_name_mr', 'mother_name_en', 'mother_aadhaar',
    'father_name_mr', 'father_name_en', 'father_aadhaar',
    'address_at_birth', 'permanent_address',
];
const OPTIONAL = ['mother_aadhaar', 'father_aadhaar'];

/** Returns [cleanData, errors]. */
function validate(array $in): array
{
    $d = [];
    $err = [];
    foreach (FIELDS as $f) {
        $d[$f] = trim((string)($in[$f] ?? ''));
        if ($d[$f] === '' && !in_array($f, OPTIONAL, true)) $err[$f] = 'आवश्यक / Required';
    }
    foreach (['child_name_en', 'mother_name_en', 'father_name_en'] as $f) $d[$f] = strtoupper($d[$f]);
    foreach (OPTIONAL as $f) {
        $d[$f] = preg_replace('/\D/', '', $d[$f]);
        if ($d[$f] === '') $d[$f] = null;
        elseif (strlen($d[$f]) !== 12) $err[$f] = 'आधार क्रमांक 12 अंकी असावा';
    }
    foreach (['application_date', 'birth_date'] as $f) {
        if ($d[$f] !== '' && !DateTime::createFromFormat('!Y-m-d', $d[$f])) $err[$f] = 'Invalid date';
    }
    if (!isset($err['title']) && !in_array($d['title'], ['श्री', 'श्रीमती', 'कु'], true)) $err['title'] = 'Invalid';
    return [$d, $err];
}

function find_declaration(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM declarations WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Validated data in, id out. */
function save_declaration(array $d, int $id = 0): int
{
    $cols = FIELDS;
    if ($id) {
        $sql = 'UPDATE declarations SET ' . implode(', ', array_map(fn($c) => "$c = :$c", $cols)) . ' WHERE id = :id';
        db()->prepare($sql)->execute($d + ['id' => $id]);
        return $id;
    }
    $sql = 'INSERT INTO declarations (' . implode(', ', $cols) . ') VALUES (:' . implode(', :', $cols) . ')';
    db()->prepare($sql)->execute($d);
    return (int)db()->lastInsertId();
}
