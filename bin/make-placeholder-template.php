<?php
declare(strict_types=1);

// Draws a clearly marked PLACEHOLDER A4 background whose lines match templates/.../v1/fields.php.
// It exists only so the full flow can be tested before the official scan is supplied. Usage: php bin/make-placeholder-template.php
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$dir = dirname(__DIR__) . '/templates/birth-declaration/v1';
$t = require "$dir/fields.php";
$dpi = 200;
$px = fn (float $mm): int => (int) round($mm / 25.4 * $dpi);
$img = imagecreatetruecolor($px(210), $px(297));
$white = imagecolorallocate($img, 255, 255, 255);
$ink = imagecolorallocate($img, 40, 40, 40);
$grey = imagecolorallocate($img, 150, 150, 150);
$red = imagecolorallocate($img, 200, 30, 30);
imagefill($img, 0, 0, $white);
imagerectangle($img, $px(8), $px(8), $px(202), $px(289), $ink);

$text = function (float $xmm, float $ymm, string $s, $color, int $font = 5) use ($img, $px) {
    imagestring($img, $font, $px($xmm), $px($ymm) - imagefontheight($font), $s, $color);
};
$text(15, 20, 'PLACEHOLDER - NOT THE OFFICIAL FORM', $red);
$text(15, 27, 'Birth registration declaration (template v1). Replace with a 200-300 DPI scan of the official form.', $grey, 3);

$labels = [
    'child_name' => 'Child name (CAPITAL letters)', 'birth_date' => 'Date of birth', 'birth_date_words' => 'Date of birth in words',
    'mother_name' => "Mother's full name", 'father_name' => "Father's full name", 'birth_address' => 'Address at time of birth',
    'permanent_address' => 'Permanent address', 'applicant_name' => 'Applicant name', 'applicant_relation' => 'Relationship',
    'applicant_address' => 'Applicant address', 'declaration_place' => 'Place', 'declaration_date' => 'Date',
];
foreach (['Child name (Marathi row - left blank)' => 50, "Mother's name (Marathi row - left blank)" => 96, "Father's name (Marathi row - left blank)" => 118] as $label => $y) {
    $text(15, $y, $label, $grey, 3);
    imageline($img, $px(75), $px($y + 1), $px(195), $px($y + 1), $grey);
}
foreach ($t['fields'] as $key => $f) {
    $text(15, $f['y'], $labels[$key], $ink, 3);
    for ($i = 0; $i < ($f['lines'] ?? 1); $i++) {
        $y = $f['y'] + 1 + $i * ($f['line_gap'] ?? 5);
        imageline($img, $px($f['x']), $px($y), $px($f['x'] + $f['w']), $px($y), $grey);
    }
}
$text(15, 222, 'Declaration text (pre-printed in Marathi on the official form)', $grey, 3);
imagerectangle($img, $px(130), $px(240), $px(195), $px(262), $grey);
$text(132, 260, 'Signature (sign by hand)', $grey, 3);
imagerectangle($img, $px(15), $px(268), $px(195), $px(286), $grey);
$text(17, 274, 'For office use only', $grey, 3);

imagejpeg($img, "$dir/background.jpg", 85);
echo "Wrote $dir/background.jpg\n";
