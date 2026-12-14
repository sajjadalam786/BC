<?php
require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/auth.php';
require_admin();
require __DIR__ . '/../src/declaration.php';

$id = (int)($_GET['id'] ?? 0);
$row = array_fill_keys(FIELDS, '');
$row['application_date'] = date('Y-m-d');
$errors = [];
$saved = isset($_GET['saved']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$row, $errors] = validate($_POST);
    if (!$errors) {
        $id = save_declaration($row, $id);
        header("Location: index.php?id=$id&saved=1");
        exit;
    }
} elseif ($id) {
    $row = find_declaration($id) ?? exit('Record not found');
}

/** Input on screen; in print, $print html or the value as plain text (inputs can't wrap, so long values got cut). */
function f(string $name, string $type = 'text', string $extra = '', ?string $print = null): string
{
    global $row, $errors;
    $cls = isset($errors[$name]) ? ' class="bad"' : '';
    $title = isset($errors[$name]) ? ' title="' . e($errors[$name]) . '"' : '';
    $input = "<input type=\"$type\" name=\"$name\" value=\"" . e($row[$name] ?? '') . "\"$cls$title $extra>";
    return '<span class="screen-only">' . $input . '</span>' . ($print ?? pv($type === 'date' && $row[$name] ? date('d/m/Y', strtotime($row[$name])) : $row[$name]));
}
function pv(?string $v): string
{
    // shortcut: font steps by character count, not measured width; enough to keep 200-char values on one A4 page.
    $len = mb_strlen((string)$v);
    $size = $len === 0 ? ' empty' : ($len > 120 ? ' xlong' : ($len > 60 ? ' long' : ''));
    return '<span class="print-only pv' . $size . '">' . e($v) . '</span>';
}
/** Print-only row of $n boxed cells, one character each, like the paper form. */
function cells(?string $v, int $n): string
{
    $c = str_split(str_pad((string)$v, $n));
    return '<span class="cells print-only">' . implode('', array_map(fn($ch) => '<i>' . e(trim($ch)) . '</i>', $c)) . '</span>';
}
function ta(string $name): string
{
    global $row, $errors;
    $cls = isset($errors[$name]) ? ' bad' : '';
    return "<textarea name=\"$name\" rows=\"3\" class=\"screen-only$cls\">" . e($row[$name] ?? '') . '</textarea>' . pv($row[$name]);
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>जन्म नोंदणी - बाळाच्या नावाचे घोषणापत्र</title>
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<nav class="toolbar">
    <a href="index.php">+ New Form</a>
    <a href="admin/?page=forms">All Forms</a>
    <a href="admin/">Dashboard</a>
    <?php if ($id): ?><button type="button" onclick="window.print()">Print</button><?php endif ?>
    <?php if ($saved): ?><span class="ok">जतन केले (Saved) #<?= $id ?></span><?php endif ?>
    <?php if ($errors): ?><span class="err">कृपया लाल रंगातील रकाने तपासा (Please fix highlighted fields)</span><?php endif ?>
</nav>

<form method="post" class="paper">
    <div class="head-right">
        <label>अर्जदाराचे पुर्ण नांव : <?= f('applicant_name') ?></label>
        <label>पत्ता - <?= f('applicant_address') ?></label>
        <label>दिनांक– <?= f('application_date', 'date') ?></label>
    </div>

    <p class="to">प्रति,<br>मा. निबंधक,<br>जन्म-मृत्यु विभाग</p>

    <p class="subject">विषय - जन्म नोंदणीमध्ये बाळाच्या नावाची नोंद करताना करावयाचे घोषणापत्र</p>

    <p class="body">
        मी खाली सही करणार, (अर्जदाराचे नांव)
        <select name="title" class="<?= isset($errors['title']) ? 'bad' : '' ?>">
            <option value="">श्री/श्रीमती/कु</option>
            <?php foreach (['श्री', 'श्रीमती', 'कु'] as $t): ?>
                <option <?= $row['title'] === $t ? 'selected' : '' ?>><?= $t ?></option>
            <?php endforeach ?>
        </select>
        <span class="mirror"><?= e($row['applicant_name']) ?: '................................' ?></span>
        (बाळाशी नाते <?= f('relation', 'text', 'class="short" placeholder="आई / वडील"') ?>) विनंती करतो/करते की,
        जन्म दिनांक <span class="mirror"><?= $row['birth_date'] ? date('d/m/Y', strtotime($row['birth_date'])) : '..........' ?></span>
        रोजी (रुग्णालयाचे नांव/घरी) <?= f('birth_place', 'text', 'class="medium"') ?>
        येथे जन्म झालेल्या बाळाचे नांव निश्चित केलेले आहे. सदरहु बाळाच्या नावाची नोंद आपलेकडील जन्म
        अभिलेखात घेण्यात यावी. तसेच मला बाळाचे जन्म प्रमाणपत्र नावासहित वितरित करण्यात यावे, ही विनंती आहे.
    </p>

    <table class="grid">
        <tr><th rowspan="2">बालकाचे नाव<small>Child name</small></th><td class="sub">मराठी</td><td><?= f('child_name_mr') ?></td></tr>
        <tr><td class="sub">इंग्रजी <small>(Capital letter)</small></td><td><?= f('child_name_en', 'text', 'class="caps"') ?></td></tr>

        <tr><th rowspan="2">जन्म दिनांक<small>Birth Date</small></th><td class="sub">अंकी</td><td><?= f('birth_date', 'date', '', cells($row['birth_date'] ? date('dmY', strtotime($row['birth_date'])) : '', 8)) ?></td></tr>
        <tr><td class="sub">अक्षरी</td><td><?= f('birth_date_words') ?></td></tr>

        <tr><th rowspan="2">आईचे पूर्ण नाव<small>Mother's full Name</small></th><td class="sub">मराठी</td><td><?= f('mother_name_mr') ?></td></tr>
        <tr><td class="sub">इंग्रजी <small>(Capital letter)</small></td><td><?= f('mother_name_en', 'text', 'class="caps"') ?></td></tr>
        <tr><th colspan="2">आईचा आधार कार्ड क्रमांक (असल्यास)</th><td><?= f('mother_aadhaar', 'text', 'class="boxes" inputmode="numeric" maxlength="12" pattern="\d{12}"', cells($row['mother_aadhaar'], 12)) ?></td></tr>

        <tr><th rowspan="2">वडिलांचे पूर्ण नाव<small>Father's full Name</small></th><td class="sub">मराठी</td><td><?= f('father_name_mr') ?></td></tr>
        <tr><td class="sub">इंग्रजी <small>(Capital letter)</small></td><td><?= f('father_name_en', 'text', 'class="caps"') ?></td></tr>
        <tr><th colspan="2">वडिलांचा आधार कार्ड क्रमांक (असल्यास)</th><td><?= f('father_aadhaar', 'text', 'class="boxes" inputmode="numeric" maxlength="12" pattern="\d{12}"', cells($row['father_aadhaar'], 12)) ?></td></tr>

        <tr><th>जन्माच्या वेळी आई वडिलांचा पत्ता<small>Address - At time of Birth</small></th><td colspan="2"><?= ta('address_at_birth') ?></td></tr>
        <tr><th>आई वडिलांचा कायमचा पत्ता<small>Permanent Address</small></th><td colspan="2"><?= ta('permanent_address') ?></td></tr>
    </table>

    <p>बाळाच्या आई व वडीलांचे आधार कार्ड / छायाचित्र असलेले ओळखपत्रांची छायांकित प्रत पुरावा म्हणुन सोबत जोडलेली आहे.</p>
    <p class="indent">वर दिलेली माहिती सत्य व बरोबर असून, त्यामध्ये बाळाचे नाव / जन्म दिनांक / आईचे नाव / वडिलांचे नाव /
        जन्म वेळेचे ठिकाण व पत्ता इत्यादी मध्ये भविष्यात कोणत्याही प्रकारचा बदल होणार नाही, याची मला पूर्ण जाणीव आहे.
        मी आपणास दिलेल्या वरील माहितीस मी सर्वस्वी जबाबदार आहे.</p>

    <p class="sign">अर्जदाराची सही</p>
    <p class="note">टिप : अर्जदार हा बालकाचे आई - वडिल नसल्यास आई - वडिलांचे संमतीपत्र जोडणे आवश्यक आहे.</p>

    <div class="office">
        <div class="office-head"><u>कार्यालयीन कामासाठी</u><span>अर्जदाराचा सदरहु अर्ज कायम अभिलेख म्हणुन कलम करावा.</span></div>
        <ul>
            <li>अर्जदाराने दिलेल्या माहितीची नोंद, जन्म नोंदणी रजिस्टरमध्ये घेण्यात आलेली आहे.</li>
            <li>अर्जदारास नावासहित जन्म प्रमाणपत्र देण्यात आले.</li>
        </ul>
        <div class="office-foot"><span>दिनांक :<br>ठिकाण :</span><span>निबंधक जन्म-मृत्यु<br>नाव व सही</span></div>
    </div>

    <div class="actions"><button type="submit"><?= $id ? 'Update' : 'Save' ?></button></div>
</form>
</body>
</html>
