<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

use App\{Config, FormSchema, Http, Payments};

Http::startSession('bc_s');
// Razorpay Checkout loads its script and iframe from *.razorpay.com. Verify in test mode after any CSP change.
Http::securityHeaders("default-src 'self'; script-src 'self' https://*.razorpay.com; frame-src https://*.razorpay.com; connect-src 'self' https://*.razorpay.com; img-src 'self' data: https://*.razorpay.com; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
$business = Config::get('BUSINESS_NAME', 'Birth Declaration Form Help');
$price = number_format(Payments::price() / 100);
$support = Config::get('SUPPORT_EMAIL', '');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= Http::e(Http::csrfToken()) ?>">
<title><?= Http::e($business) ?>: Marathi birth registration declaration form</title>
<meta name="description" content="Fill the Marathi birth registration declaration form in English, check every value, pay securely and download a print-ready PDF.">
<link rel="stylesheet" href="assets/app.css">
<script type="application/json" id="schema"><?= json_encode(FormSchema::FIELDS, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="assets/app.js" defer></script>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<header class="topbar">
  <div class="wrap topbar-inner">
    <span class="brand"><span class="brand-mark" aria-hidden="true">✦</span><?= Http::e($business) ?></span>
    <span class="chip">Private form-filling service · not a government website</span>
    <button type="button" class="link" id="logout" hidden>Sign out</button>
  </div>
</header>

<main id="main" class="wrap">
  <section class="hero" aria-labelledby="hero-title">
    <p class="eyebrow">Marathi birth registration declaration</p>
    <h1 id="hero-title">Your declaration form, filled in correctly and ready to print.</h1>
    <p class="lead">Type the details in English or upload your documents. Check every value, pay ₹<?= Http::e($price) ?>, and download the official-layout form as a PDF.</p>
    <ol class="steps" aria-label="How it works">
      <li><b>1</b> Verify your email</li>
      <li><b>2</b> Enter or upload details</li>
      <li><b>3</b> Review every value</li>
      <li><b>4</b> Pay ₹<?= Http::e($price) ?> securely</li>
      <li><b>5</b> Download &amp; print</li>
    </ol>
    <ul class="promises">
      <li>Names are printed <strong>exactly as you type them</strong>: never translated or “corrected”.</li>
      <li>Uploaded documents are read once and <strong>never stored</strong>.</li>
      <li>Payments by <strong>Razorpay</strong>. You only pay after you have checked everything.</li>
    </ul>
  </section>

  <div id="flash" class="flash" role="alert" hidden></div>

  <!-- Step: sign in -->
  <section class="card" id="view-login" aria-labelledby="login-title">
    <h2 id="login-title" tabindex="-1">Start with your mobile number and email</h2>
    <p class="muted">We email you a 6-digit code. Your forms are linked to this email, so you can come back to them.</p>
    <form id="form-otp-send" novalidate>
      <div class="grid2">
        <div class="field"><label for="mobile">Mobile number</label>
          <input id="mobile" name="mobile" inputmode="tel" autocomplete="tel" placeholder="98XXXXXXXX" required><p class="err" id="err-mobile"></p></div>
        <div class="field"><label for="email">Email</label>
          <input id="email" name="email" type="email" autocomplete="email" placeholder="you@example.com" required><p class="err" id="err-email"></p></div>
      </div>
      <button class="btn primary" type="submit">Email me a code</button>
    </form>
    <form id="form-otp-verify" hidden novalidate>
      <div class="field narrow"><label for="code">6-digit code sent to <span id="sent-to"></span></label>
        <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required><p class="err" id="err-code"></p></div>
      <button class="btn primary" type="submit">Verify</button>
      <button class="btn ghost" type="button" id="otp-back">Change details</button>
    </form>
  </section>

  <!-- Step: dashboard -->
  <section class="card" id="view-home" hidden aria-labelledby="home-title">
    <h2 id="home-title" tabindex="-1">Your forms</h2>
    <p class="muted">Signed in as <span id="who"></span>.</p>
    <ul class="records" id="records"></ul>
    <div class="panel">
      <h3>Start a new form</h3>
      <label class="check"><input type="checkbox" id="c-processing"> <span id="t-processing"></span> <em>(required)</em></label>
      <label class="check"><input type="checkbox" id="c-ai"> <span id="t-ai"></span> <em>(optional: lets you upload documents instead of typing)</em></label>
      <label class="check"><input type="checkbox" id="c-email"> <span id="t-email"></span></label>
      <button class="btn primary" type="button" id="new-form">Start new form</button>
    </div>
    <details class="panel">
      <summary>Use an AI assistant (advanced)</summary>
      <p class="muted">Connect an assistant that supports MCP (for example Claude Code). It can fill drafts for you. You still check, confirm and pay here.</p>
      <label class="check"><input type="checkbox" id="c-mcp"> <span id="t-mcp"></span></label>
      <button class="btn ghost" type="button" id="mcp-create">Create 24-hour access token</button>
      <button class="btn ghost" type="button" id="mcp-revoke">Revoke all tokens</button>
      <div id="mcp-out" class="mono-box" hidden></div>
    </details>
  </section>

  <!-- Step: enter details -->
  <section class="card" id="view-form" hidden aria-labelledby="form-title">
    <div class="card-head">
      <h2 id="form-title" tabindex="-1">Child and parent details</h2>
      <button class="btn ghost small" type="button" data-go="home">← Your forms</button>
    </div>
    <div class="note">Type every value in <strong>English</strong>. The Marathi rows on the form stay blank, and the Marathi printed text stays exactly as on the official form.</div>
    <div class="panel upload" id="upload-panel" hidden>
      <h3>Fill from documents <span class="badge">optional</span></h3>
      <p class="muted">Birth certificate, hospital discharge summary, etc. JPG, PNG or PDF, up to 3 files of 5 MB. Files are read once and not stored. Anything unclear is flagged for you to check.</p>
      <input type="file" id="files" accept=".jpg,.jpeg,.png,.pdf" multiple aria-label="Choose documents">
      <button class="btn ghost" type="button" id="extract">Read my documents</button>
    </div>
    <form id="form-fields" novalidate>
      <div id="fields" class="fields"></div>
      <div class="actions">
        <button class="btn primary" type="submit">Save and review</button>
        <span class="muted" id="save-state" aria-live="polite"></span>
      </div>
    </form>
  </section>

  <!-- Step: review & pay -->
  <section class="card" id="view-review" hidden aria-labelledby="review-title">
    <div class="card-head">
      <h2 id="review-title" tabindex="-1">Check exactly what will be printed</h2>
      <button class="btn ghost small" type="button" data-go="form">← Edit details</button>
    </div>
    <table class="review"><tbody id="review-rows"></tbody></table>
    <ul class="muted small-list">
      <li>The Marathi name rows are left blank. The printed Marathi text of the form is unchanged.</li>
      <li>Sign the form by hand after printing. The office-use section stays empty.</li>
    </ul>
    <label class="check strong"><input type="checkbox" id="confirm-check"> I have checked every value. It is correct and spelled exactly as it should be printed.</label>
    <button class="btn primary big" type="button" id="pay">Confirm and pay ₹<?= Http::e($price) ?></button>
    <p class="muted small">This fee is for preparing the form only. It is not a government fee and does not guarantee registration.</p>
  </section>

  <!-- Step: download -->
  <section class="card" id="view-done" hidden aria-labelledby="done-title">
    <h2 id="done-title" tabindex="-1">Your form is ready</h2>
    <p id="done-text">Payment received. Download the PDF, print it on A4 paper at <strong>100% / “Actual size”</strong>, sign it and submit it at the registrar's office.</p>
    <div class="actions">
      <button class="btn primary" type="button" id="download">Download PDF</button>
      <button class="btn ghost" type="button" id="print">Open to print</button>
      <button class="btn ghost" type="button" id="email-copy">Email me a copy</button>
      <button class="btn ghost" type="button" data-go="home">Your forms</button>
    </div>
  </section>
</main>

<footer class="footer">
  <div class="wrap">
    <p><strong><?= Http::e($business) ?></strong> is a private document-preparation service. We are not a government body, we do not issue birth certificates and we cannot guarantee registration.</p>
    <p>Privacy: unpaid drafts are deleted after <?= (int) Config::get('RETENTION_DRAFT_DAYS', '7') ?> days and paid form details after <?= (int) Config::get('RETENTION_PAID_DAYS', '90') ?> days. Uploaded documents are never stored. We do not collect Aadhaar numbers.<?php if ($support): ?> Questions, corrections or grievances: <a href="mailto:<?= Http::e($support) ?>"><?= Http::e($support) ?></a>.<?php endif; ?></p>
  </div>
</footer>
<div id="toast" class="toast" role="status" aria-live="polite" hidden></div>
</body>
</html>
