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

function f(string $name, string $type = 'text', string $extra = ''): string
{
    global $row, $errors;
    $cls = isset($errors[$name]) ? ' class="bad"' : '';
    $title = isset($errors[$name]) ? ' title="' . e($errors[$name]) . '"' : '';
    $max = isset(LIMITS[$name]) ? ' maxlength="' . LIMITS[$name] . '"' : '';
    return "<input type=\"$type\" name=\"$name\" value=\"" . e($row[$name] ?? '') . "\"$cls$title$max $extra>";
}
/** Aadhaar input drawn over 12 bordered cells (real borders stay exact in PDF; a background gradient drifted). */
function boxes(string $name): string
{
    return '<span class="boxwrap">' . f($name, 'text', 'class="boxes" inputmode="numeric" maxlength="12" pattern="\d{12}"')
        . '<span class="cells-bg" aria-hidden="true">' . str_repeat('<i></i>', 12) . '</span></span>';
}
/** Textarea that grows with its text, so long values wrap on screen and in the PDF alike. */
function ta(string $name, int $rows = 2, string $class = ''): string
{
    global $row, $errors;
    $cls = trim("grow $class" . (isset($errors[$name]) ? ' bad' : ''));
    return "<textarea name=\"$name\" rows=\"$rows\" maxlength=\"" . LIMITS[$name] . "\" class=\"$cls\">" . e($row[$name] ?? '') . '</textarea>';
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
        <label>अर्जदाराचे पुर्ण नांव : <?= ta('applicant_name', 1, 'line') ?></label>
        <label>पत्ता - <?= ta('applicant_address', 1, 'line') ?></label>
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
        <tr><th rowspan="2">बालकाचे नाव<small>Child name</small></th><td class="sub">मराठी</td><td><?= ta('child_name_mr', 1, 'line') ?></td></tr>
        <tr><td class="sub">इंग्रजी <small>(Capital letter)</small></td><td><?= ta('child_name_en', 1, 'line caps') ?></td></tr>

        <tr><th rowspan="2">जन्म दिनांक<small>Birth Date</small></th><td class="sub">अंकी</td><td><?= f('birth_date', 'date') ?></td></tr>
        <tr><td class="sub">अक्षरी</td><td><?= ta('birth_date_words', 1, 'line') ?></td></tr>

        <tr><th rowspan="2">आईचे पूर्ण नाव<small>Mother's full Name</small></th><td class="sub">मराठी</td><td><?= ta('mother_name_mr', 1, 'line') ?></td></tr>
        <tr><td class="sub">इंग्रजी <small>(Capital letter)</small></td><td><?= ta('mother_name_en', 1, 'line caps') ?></td></tr>
        <tr><th colspan="2">आईचा आधार कार्ड क्रमांक (असल्यास)</th><td><?= boxes('mother_aadhaar') ?></td></tr>

        <tr><th rowspan="2">वडिलांचे पूर्ण नाव<small>Father's full Name</small></th><td class="sub">मराठी</td><td><?= ta('father_name_mr', 1, 'line') ?></td></tr>
        <tr><td class="sub">इंग्रजी <small>(Capital letter)</small></td><td><?= ta('father_name_en', 1, 'line caps') ?></td></tr>
        <tr><th colspan="2">वडिलांचा आधार कार्ड क्रमांक (असल्यास)</th><td><?= boxes('father_aadhaar') ?></td></tr>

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
<script>
// Grow textareas to fit their text (fallback for browsers without CSS field-sizing); Enter is blocked in one-line fields.
// JS sizing only where CSS field-sizing is missing: a fixed height would not re-fit the print layout.
const native = CSS.supports('field-sizing', 'content');
document.querySelectorAll('textarea.grow').forEach(t => {
    if (t.classList.contains('line')) t.addEventListener('keydown', ev => { if (ev.key === 'Enter') ev.preventDefault(); });
    if (native) return;
    const fit = () => { t.style.height = 'auto'; t.style.height = t.scrollHeight + 'px'; };
    fit();
    t.addEventListener('input', fit);
    addEventListener('resize', fit);
});
</script>
</body>
</html>
