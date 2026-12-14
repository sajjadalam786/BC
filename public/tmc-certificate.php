<?php
require __DIR__ . '/../src/db.php';
require __DIR__ . '/../src/auth.php';
require_admin();
require __DIR__ . '/../src/certificate.php';

$id = (int)($_GET['id'] ?? 0);
$row = array_fill_keys(CERT_FIELDS, null);
$row['application_date'] = date('Y-m-d');
$errors = [];
$saved = isset($_GET['saved']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$row, $errors] = cert_validate($_POST);
    if (!$errors) {
        $id = cert_save($row, $id);
        header("Location: tmc-certificate.php?id=$id&saved=1");
        exit;
    }
} elseif ($id) {
    $row = cert_find($id) ?? exit('Record not found');
}

function c(string $name, string $type = 'text', string $extra = ''): string
{
    global $row, $errors;
    $cls = isset($errors[$name]) ? ' bad' : '';
    $max = isset(CERT_LIMITS[$name]) ? ' maxlength="' . CERT_LIMITS[$name] . '"' : '';
    return "<input type=\"$type\" name=\"$name\" value=\"" . e($row[$name] ?? '') . "\" class=\"ln$cls\"$max $extra>";
}
function cta(string $name, int $rows): string
{
    global $row, $errors;
    $cls = isset($errors[$name]) ? ' bad' : '';
    return "<textarea name=\"$name\" rows=\"$rows\" maxlength=\"" . CERT_LIMITS[$name] . "\" class=\"lines$cls\">" . e($row[$name] ?? '') . '</textarea>';
}
function csel(string $name): string
{
    global $row, $errors;
    $o = '<option value=""></option>';
    foreach (CERT_CHOICES[$name] as $v) $o .= '<option' . ($row[$name] === $v ? ' selected' : '') . ">$v</option>";
    return "<select name=\"$name\" class=\"ln" . (isset($errors[$name]) ? ' bad' : '') . "\">$o</select>";
}
$office = fn(array $labels) => implode('', array_map(fn($l) => "<div class=\"r\"><span>$l</span><i class=\"blank\"></i></div>", $labels));
?>
<!DOCTYPE html>
<html lang="mr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ठाणे महानगरपालिका - जन्म / मृत्यु दाखले मिळण्यासाठी अर्ज</title>
<link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="assets/css/tmc.css">
</head>
<body>
<nav class="toolbar">
    <a href="tmc-certificate.php">+ New Form</a>
    <a href="admin/?page=forms&type=tmc_certificate">All Forms</a>
    <a href="admin/">Dashboard</a>
    <?php if ($id): ?><button type="button" onclick="window.print()">Print</button><?php endif ?>
    <?php if ($saved): ?><span class="ok">जतन केले (Saved) #<?= $id ?></span><?php endif ?>
    <?php if ($errors): ?><span class="err">कृपया लाल रंगातील रकाने तपासा (Please fix highlighted fields)</span><?php endif ?>
</nav>

<form method="post" class="tmc">
<div class="paper">
    <div class="t-title">
        <h1>ठाणे महानगरपालिका, ठाणे</h1>
        <h2>जन्म / मृत्यु</h2>
        <label class="kr">क्रमांक <?= c('serial_no') ?></label>
        <h3>दाखले मिळण्यासाठी अर्ज</h3>
    </div>

    <div class="t-top">
        <label class="rno">र. नं. <span class="box4"><?= c('r_no', 'text', 'inputmode="numeric" pattern="\d{1,4}"') ?><span class="cells-bg" aria-hidden="true"><i></i><i></i><i></i><i></i></span></span></label>
        <div class="appl">
            <div>अर्जदार - नांव व पत्ता</div>
            <?= c('applicant_name', 'text', 'placeholder="नांव"') ?>
            <?= cta('applicant_address', 2) ?>
        </div>
    </div>

    <div class="t-to">
        <p>प्रति<br>निबंधक<br>जन्म / मृत्यू विभाग<br>ठाणे महानगरपालिका, ठाणे</p>
        <label class="dt">दिनांक - <?= c('application_date', 'date') ?></label>
    </div>

    <p class="t-intro">जन्म/मृत्यु नोंदणीचे पाठीमागे दिलेले सर्व नियम / माहिती मी नीट वाचली असून त्या नियमाधीन राहून मी जन्म-मृत्यु दाखले मिळण्यासाठी हा अर्ज सादर करीत आहे. आवश्यक व खरी माहिती खालील प्रमाणे आहे.</p>

    <div class="cols">
        <div>
            <div class="r"><span>१) जन्म तारीख</span><?= c('birth_date', 'date') ?></div>
            <div class="r"><span>२) जन्म ठिकाण</span><?= c('birth_place') ?></div>
            <div class="r"><span>३) मुलगा / मुलगी</span><?= csel('child_gender') ?></div>
            <div class="r in"><span>ठेवलेले नांव</span><?= c('child_name') ?></div>
            <div class="r"><span>४) आई वडीलांचे नांव</span><?= c('parents_name') ?></div>
            <div class="r"><span>५) जन्माच्या वेळीचा पत्ता</span><?= c('birth_address') ?></div>
            <div class="r ta"><span>६) कायम पत्ता</span><?= cta('birth_permanent_address', 2) ?></div>
            <div class="r"><span>७)अर्जाचे कारण</span><?= c('birth_reason') ?></div>
        </div>
        <div>
            <div class="r"><span>१) मृत्यु तारीख</span><?= c('death_date', 'date') ?></div>
            <div class="r"><span>२) मृत्यु ठिकाण</span><?= c('death_place') ?></div>
            <div class="r in"><span>नांव</span><?= c('deceased_name') ?></div>
            <div class="r"><span>३) स्त्री / पुरुष</span><?= csel('deceased_gender') ?></div>
            <div class="r"><span>४) आई, वडील, पतीचे नांव</span><?= c('relative_name') ?></div>
            <div class="r"><span>५) मृत्युसमयीचा पत्ता</span><?= c('death_address') ?></div>
            <div class="r ta"><span>६) कायम पत्ता</span><?= cta('death_permanent_address', 2) ?></div>
            <div class="r"><span>७)अर्जाचे कारण</span><?= c('death_reason') ?></div>
        </div>
    </div>

    <p class="t-note">अनावश्यक मजकुरावर X काट मारावी.<br>वरील माहिती पूर्ण खरी असून त्याची जबाबदारी माझ्यावर राहील.</p>
    <p class="t-sign">अर्जदाराची सही</p>

    <div class="t-office">
        <h3>ठाणे महानगरपालिका कार्यालयासाठी</h3>
        <div class="rno">र. नं. <span class="box4 static"><span class="cells-bg"><i></i><i></i><i></i><i></i></span></span></div>
        <div class="cols">
            <div><?= $office(['१) जन्म तारीख', '२) जन्म ठिकाण', '३) मुलगा / मुलगी', '४) आई वडीलांचे नांव', '५) पत्ता']) ?></div>
            <div><?= $office(['१) मृत्यु तारीख', '२) मृत्यु ठिकाण', '३) स्त्री / पुरुष', '४) पती / वडील पूर्ण नांव', '५) पत्ता']) ?></div>
        </div>
        <p class="t-reg">सही निबंधक</p>
    </div>
</div>

<div class="paper rules">
    <h2>सर्वसामान्य नियम / अटी</h2>
    <ol class="rl">
        <li><b>१)</b><b>जन्मदाखल्याच्या संदर्भात :</b></li>
        <li><b>अ)</b><span>जन्मदाखले नोंदी झाल्यानंतर व दिलेल्या तारखेलाच मिळतील.</span></li>
        <li><b>ब)</b><span>मुलाच्या ठेवलेल्या नावांत बदल करता येत नाही, सबब प्रथम दाखला मुलाच्या आईवडिलांनी भरल्यास चुका होणार नाहीत. अर्जदाराने भरलेल्या अर्जातील माहितीची जबाबदारी अर्जदारावर राहिल. सबब प्रथम अर्जावर आई / वडिलांची सही आवश्यक.</span></li>
        <li><b>क)</b><span>मुलाचे नांव सोडून अन्य दुरुस्तीसाठी दाखला फी वेगळी भरावी लागेल.</span></li>
        <li><b>ड)</b><span>दाखले मूळ नोंदीनुसारच मिळतील. तारीख दिल्यापासून ३ महिन्यात दाखला न नेल्यास फी व अर्ज परत भरावा लागले. हा अर्ज ३ महिने वैद्य राहिल.</span></li>
        <li><b>इ)</b><span>पावती शिवाय दाखला देणेत येणार नाही.</span></li>
        <li><b>ई)</b><span>आई वडिलांचे नावात दुरुस्ती असल्यास बाळाच्या जन्म / व्यक्तीच्या मृत्यूपुर्वीचे ३ शासकीय पुरावे सादर करणे ॲफीडेव्हीट नोटरी व डिक्लरेशन करणे आवश्यक.</span></li>

        <li class="gap"><b>२)</b><b>मृत्यु दाखल्याच्या संदर्भात :</b></li>
        <li><b>अ)</b><span>वरील प्रमाणे फक्त ‘मृत्यु दाखले’ असा शब्द बदलावा व पूर्ण वाक्य वरील प्रमाणे वाचावे.</span></li>
        <li><b>ब)</b><span>डॉक्टरांनी दिलेल्या मृत्यु कारण दाखल्याप्रमाणे मृत्युनोंदी होतात, सबब त्या नुसारच दाखले देणेत येतील व त्या नोंदीही त्या नुसारच होतील. नावांतील चुका टाळण्यासाठी मृतव्यक्तिच्या वारसांनी दक्षता घ्यावी.</span></li>
        <li><b>क)</b><span>मृत व्यक्तीच्या नावात किंवा माहितीत काही बदल / दुरुस्ती असल्यास आकार (फी) परत भरावी लागेल.</span></li>
        <li><b>ड)</b><span>हा अर्ज 3 महिने वैद्य राहील. तरी दाखले पावतीच्या तारखेपासून ३ महिने दिले जातील, त्या नंतर अर्ज व फी परत भरावी लागेल.</span></li>
        <li><b>इ)</b><span>पावती आणले शिवाय दाखला दिला जाणार नाही.</span></li>
        <li><b>फ)</b><span>मृत्युची नोंद मृत्यु झाल्याच्या ठिकाणी होते, दाखलाही तेथूनच मिळेल. हद्दीबाहेर मृत्यु झाल्यास अंत्यसंस्कार ठ.म.पा. हद्दीत झाल्यास अंत्य संस्काराचा उतारा दिला जाईल.</span></li>

        <li class="gap"><b>३)</b><b>सर्वसाधारण (जन्म मृत्युदाखल्यासाठी)</b></li>
        <li><b>अ)</b><span>जन्म मृत्यु जेथे झाला असेल तेथूनच दाखले मिळतात.</span></li>
        <li><b>ब)</b><span>जन्म / मृत्यु ज्या गांवी झाला त्याच गावात दाखले मिळतात.</span></li>

        <li class="gap"><b></b><b>(विहीत मुदतीनंतर नोंद करावयाची असल्यास)</b></li>
        <li><b>क)</b><span>एक वर्षा नंतरच्या जन्म / मृत्युच्या नोंदी महागरपालिकेस घेता येत नाहीत. त्यासाठी मा. तहसिलदार यांचे कार्यालयातून ‘‘कोर्ट ऑर्डर’’ आणावी लागते. त्यासाठी योग्य आकार घेऊन पत्र ठाणे महानगरपालिका देते. त्यासाठी रेशनकार्ड, ॲफिडेव्हीट निवासाचा पुरावा सादर करावा.</span></li>
        <li><b>ड)</b><span>या कार्यालयातून दिलेले दाखले जन्म मृत्यु नोंदणी कायदा १९४९ व महाराष्ट्र ज. मृ. नोंदणी अधिनियम १९७६ यांस अधिक राहून देणेत येतात.</span></li>
        <li><b>इ)</b><span>आकार, फी व दाखल्याचे शुल्क महापालिकेच्या ठरावाप्रमाणे घेतले जाते, ते वेळोवेळी बदलते.</span></li>
    </ol>
    <p class="last">वरील सर्व माहिती मी वाचली असून, त्यास अनुसरून हा अर्ज सादर करीत आहोत.</p>

    <div class="r-sign">
        <div><span>नांव</span><i class="blank"><?= e($row['applicant_name'] ?? '') ?></i></div>
        <div><span>सही</span><i class="blank"></i></div>
        <p>अर्जदार</p>
    </div>
    <p class="r-tip">टिप : आवश्यक ती फी भरावी लागेल.</p>
</div>

<div class="actions"><button type="submit"><?= $id ? 'Update' : 'Save' ?></button></div>
</form>
</body>
</html>
