<?php
// Template v1: field positions in millimetres on an A4 page (origin top-left, y = text baseline).
// These coordinates match the PLACEHOLDER background. When the official scan arrives:
//   1. save it as background.jpg (A4, 200-300 DPI, RGB) in this folder,
//   2. set 'placeholder' => false,
//   3. recalibrate every x / y / w using Admin -> Calibration (see docs/PDF-CALIBRATION.md).
// Fields that are not listed here (Marathi rows, signature, office section) are never printed.
return [
    'version' => 'v1',
    'placeholder' => true,
    'page' => [210, 297],
    'background' => 'background.jpg',
    'fields' => [
        'child_name'         => ['x' => 75, 'y' => 60,  'w' => 120, 'size' => 12],
        'birth_date'         => ['x' => 75, 'y' => 72,  'w' => 50,  'size' => 12],
        'birth_date_words'   => ['x' => 75, 'y' => 84,  'w' => 120, 'size' => 11],
        'mother_name'        => ['x' => 75, 'y' => 106, 'w' => 120, 'size' => 11],
        'father_name'        => ['x' => 75, 'y' => 128, 'w' => 120, 'size' => 11],
        'birth_address'      => ['x' => 75, 'y' => 140, 'w' => 120, 'size' => 10, 'lines' => 2, 'line_gap' => 6],
        'permanent_address'  => ['x' => 75, 'y' => 158, 'w' => 120, 'size' => 10, 'lines' => 2, 'line_gap' => 6],
        'applicant_name'     => ['x' => 75, 'y' => 176, 'w' => 120, 'size' => 11],
        'applicant_relation' => ['x' => 75, 'y' => 188, 'w' => 60,  'size' => 11],
        'applicant_address'  => ['x' => 75, 'y' => 200, 'w' => 120, 'size' => 10, 'lines' => 2, 'line_gap' => 6],
        'declaration_place'  => ['x' => 38, 'y' => 250, 'w' => 60,  'size' => 11],
        'declaration_date'   => ['x' => 38, 'y' => 258, 'w' => 50,  'size' => 11],
    ],
];
