<?php
// Registry of form types shown in Admin > Forms, grouped by category. Add a new form = one entry here + its page + its table.
const FORM_TYPES = [
    'birth_declaration' => [
        'title' => 'बाळाच्या नावाचे घोषणापत्र (Birth name declaration)', 'category' => 'Birth & Death',
        'table' => 'declarations', 'page' => 'index.php',
        'cols' => ['applicant_name' => 'Applicant', 'child_name_mr' => 'Child (Marathi)', 'child_name_en' => 'Child (English)', 'birth_date' => 'Birth date'],
        'search' => ['applicant_name', 'child_name_en', 'child_name_mr'],
    ],
    'tmc_certificate' => [
        'title' => 'ठाणे म.पा. जन्म / मृत्यु दाखला अर्ज (TMC certificate application)', 'category' => 'Birth & Death',
        'table' => 'certificate_applications', 'page' => 'tmc-certificate.php',
        'cols' => ['applicant_name' => 'Applicant', 'child_name' => 'Child', 'deceased_name' => 'Deceased', 'application_date' => 'Applied on'],
        'search' => ['applicant_name', 'child_name', 'deceased_name'],
    ],
    // 'rto_...' => ['category' => 'RTO', ...],
];
