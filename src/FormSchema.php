<?php
declare(strict_types=1);

namespace App;

/**
 * The single source of field rules. Website, AI extraction and MCP all validate through check().
 *
 * English-only rule: values must be Latin script. Devanagari is rejected, never converted.
 * Values are stored exactly as typed (only leading/trailing whitespace is trimmed).
 * Uppercase is applied only when printing, and only to fields the form labels "Capital Letter".
 * The Marathi value rows of the form are not in this schema, so nothing can ever fill them.
 */
final class FormSchema
{
    public const TEMPLATE_VERSION = 'v1';

    public const FIELDS = [
        'child_name' => ['label' => "Child's full name", 'type' => 'name', 'max' => 100, 'required' => true, 'uppercase' => true,
            'hint' => 'Printed in CAPITAL letters on the English row. The Marathi row stays blank.'],
        'birth_date' => ['label' => 'Date of birth', 'type' => 'date', 'required' => true, 'hint' => 'DD-MM-YYYY'],
        'mother_name' => ['label' => "Mother's full name", 'type' => 'name', 'max' => 150, 'required' => true],
        'father_name' => ['label' => "Father's full name", 'type' => 'name', 'max' => 150, 'required' => false],
        'birth_address' => ['label' => 'Address at the time of birth', 'type' => 'address', 'max' => 300, 'required' => true],
        'permanent_address' => ['label' => 'Permanent address', 'type' => 'address', 'max' => 300, 'required' => true],
        'applicant_name' => ['label' => 'Applicant (person declaring) full name', 'type' => 'name', 'max' => 150, 'required' => true],
        'applicant_relation' => ['label' => 'Applicant relationship to child', 'type' => 'enum', 'options' => ['Mother', 'Father', 'Guardian', 'Other'], 'required' => true],
        'applicant_address' => ['label' => 'Applicant address', 'type' => 'address', 'max' => 300, 'required' => true],
        'declaration_place' => ['label' => 'Place of declaration', 'type' => 'name', 'max' => 60, 'required' => false, 'hint' => 'Leave blank to write by hand.'],
        'declaration_date' => ['label' => 'Declaration date', 'type' => 'date', 'required' => false, 'hint' => 'DD-MM-YYYY. Leave blank to write by hand.'],
    ];

    /** Fields AI extraction may propose. The declaration details are only ever entered by the customer. */
    public const AI_FIELDS = ['child_name', 'birth_date', 'mother_name', 'father_name', 'birth_address', 'permanent_address'];

    /** Used only for calibration renders and tests. */
    public const SAMPLE = [
        'child_name' => 'Aarav Sanjay Kulkarni', 'birth_date' => '05-08-2024', 'mother_name' => 'Priya Sanjay Kulkarni',
        'father_name' => 'Sanjay Vasant Kulkarni', 'birth_address' => 'Flat 12, Shanti Apartments, Kothrud, Pune 411038',
        'permanent_address' => 'House No. 45, Ganesh Peth, Nashik 422001', 'applicant_name' => 'Priya Sanjay Kulkarni',
        'applicant_relation' => 'Mother', 'applicant_address' => 'Flat 12, Shanti Apartments, Kothrud, Pune 411038',
        'declaration_place' => 'Pune', 'declaration_date' => '10-09-2024',
    ];

    private const FORMAT_ERRORS = [
        'name' => "Use English letters only (A-Z), spaces, dot, apostrophe or hyphen.",
        'address' => "Use English letters, digits, spaces and , . / - # ( ) ' & : only.",
        'date' => 'Use DD-MM-YYYY. The date must be real, from 1900 onwards, and not in the future.',
        'enum' => 'Choose one of the listed options.',
    ];

    public const DEVANAGARI = '/[\x{0900}-\x{097F}\x{A8E0}-\x{A8FF}]/u';

    /** @return array{0: ?string, 1: ?string} [clean value or null when empty, error message or null] */
    public static function check(string $key, mixed $raw): array
    {
        $field = self::FIELDS[$key] ?? null;
        if ($field === null) {
            return [null, 'Unknown field.'];
        }
        if ($raw === null) {
            return [null, null];
        }
        if (!is_string($raw)) {
            return [null, 'Must be text.'];
        }
        if (!mb_check_encoding($raw, 'UTF-8')) {
            return [null, 'Invalid characters.'];
        }
        $value = trim(str_replace("\r\n", "\n", $raw));
        if ($value === '') {
            return [null, null];
        }
        if (preg_match(self::DEVANAGARI, $value)) {
            return [null, 'Marathi (Devanagari) text is not accepted. Please type the English spelling.'];
        }
        $max = $field['max'] ?? 300;
        if (mb_strlen($value) > $max) {
            return [null, "Too long: at most $max characters."];
        }
        $ok = match ($field['type']) {
            'name' => preg_match("/^[A-Za-z][A-Za-z .'\-]*$/", $value) === 1,
            'address' => preg_match("/^[A-Za-z0-9 ,.\/\-#()'&:\n]+$/", $value) === 1 && preg_match('/[A-Za-z]/', $value) === 1,
            'date' => self::parseDate($value) !== null,
            'enum' => in_array($value, $field['options'], true),
        };
        return $ok ? [$value, null] : [null, self::FORMAT_ERRORS[$field['type']]];
    }

    public static function parseDate(string $value): ?\DateTimeImmutable
    {
        if (!preg_match('/^(\d{2})-(\d{2})-(\d{4})$/', $value, $m) || !checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return null;
        }
        $date = new \DateTimeImmutable("$m[3]-$m[2]-$m[1]");
        return $date >= new \DateTimeImmutable('1900-01-01') && $date <= new \DateTimeImmutable('today') ? $date : null;
    }

    public static function missing(array $values): array
    {
        return array_keys(array_filter(self::FIELDS, fn ($f, $k) => $f['required'] && ($values[$k] ?? null) === null, ARRAY_FILTER_USE_BOTH));
    }

    /** Exactly what is printed on the form: uppercase only where the form asks, plus the date in words. */
    public static function printable(array $values): array
    {
        $out = [];
        foreach (self::FIELDS as $key => $field) {
            $value = $values[$key] ?? null;
            if ($value !== null && $value !== '') {
                $out[$key] = !empty($field['uppercase']) ? strtoupper($value) : $value;
            }
        }
        if (isset($out['birth_date'])) {
            $out['birth_date_words'] = self::dateWords($out['birth_date']);
        }
        return $out;
    }

    private const ORDINALS = [1 => 'First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth',
        'Eleventh', 'Twelfth', 'Thirteenth', 'Fourteenth', 'Fifteenth', 'Sixteenth', 'Seventeenth', 'Eighteenth', 'Nineteenth', 'Twentieth',
        'Twenty-First', 'Twenty-Second', 'Twenty-Third', 'Twenty-Fourth', 'Twenty-Fifth', 'Twenty-Sixth', 'Twenty-Seventh', 'Twenty-Eighth',
        'Twenty-Ninth', 'Thirtieth', 'Thirty-First'];
    private const ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
        'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];
    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    /** Deterministic English words for a validated date, e.g. 14-12-2026 -> "Fourteenth December Two Thousand Twenty-Six". Never AI-written. */
    public static function dateWords(string $value): string
    {
        $date = self::parseDate($value) ?? throw new \InvalidArgumentException('Invalid date');
        $year = (int) $date->format('Y');
        $rest = $year % 100;
        $yearWords = $year >= 2000 ? 'Two Thousand' : self::under100(intdiv($year, 100)) . ' Hundred';
        if ($rest) {
            $yearWords .= ' ' . self::under100($rest);
        }
        return self::ORDINALS[(int) $date->format('j')] . ' ' . $date->format('F') . ' ' . $yearWords;
    }

    private static function under100(int $n): string
    {
        return $n < 20 ? self::ONES[$n] : self::TENS[intdiv($n, 10)] . ($n % 10 ? '-' . self::ONES[$n % 10] : '');
    }
}
