<?php
require_once __DIR__ . '/certificate.php';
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
        // MCP: src/mcp.php generates list_/get_/create_/update_/delete_<tool> from this. Every form must have it.
        'mcp' => [
            'tool' => 'tmc_certificate',
            'label' => 'Thane Municipal Corporation birth/death certificate application (ठाणे महानगरपालिका जन्म / मृत्यु दाखले मिळण्यासाठी अर्ज). Fill the birth fields, the death fields, or both.',
            'fields' => CERT_FIELDS, 'required' => ['applicant_name', 'application_date'], 'limits' => CERT_LIMITS, 'enums' => CERT_CHOICES, 'dates' => CERT_DATES,
            'validate' => 'cert_validate', 'find' => 'cert_find', 'save' => 'cert_save',
            'desc' => [
                'serial_no' => 'क्रमांक (office serial, optional)', 'r_no' => 'र. नं. receipt number, up to 4 digits',
                'applicant_name' => 'Applicant name (अर्जदार नांव)', 'applicant_address' => 'Applicant address (अर्जदार पत्ता)', 'application_date' => 'दिनांक, YYYY-MM-DD',
                'birth_date' => '१) जन्म तारीख, YYYY-MM-DD', 'birth_place' => '२) जन्म ठिकाण', 'child_gender' => '३) मुलगा / मुलगी', 'child_name' => 'ठेवलेले नांव (child name)',
                'parents_name' => '४) आई वडीलांचे नांव', 'birth_address' => '५) जन्माच्या वेळीचा पत्ता', 'birth_permanent_address' => '६) कायम पत्ता (birth side)', 'birth_reason' => '७) अर्जाचे कारण (birth side)',
                'death_date' => '१) मृत्यु तारीख, YYYY-MM-DD', 'death_place' => '२) मृत्यु ठिकाण', 'deceased_name' => 'नांव (deceased person)', 'deceased_gender' => '३) स्त्री / पुरुष',
                'relative_name' => '४) आई, वडील, पतीचे नांव', 'death_address' => '५) मृत्युसमयीचा पत्ता', 'death_permanent_address' => '६) कायम पत्ता (death side)', 'death_reason' => '७) अर्जाचे कारण (death side)',
            ],
        ],
    ],
    // 'rto_...' => ['category' => 'RTO', ...],
];
