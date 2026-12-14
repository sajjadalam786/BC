<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/bootstrap.php';

use App\{AdminAuth, Audit, Crypto, Customers, Db, Forms, FormSchema, Fulfilment, Http, Payments, Pdf, Razorpay, UserError};

Http::startSession('bc_admin');
Http::securityHeaders("default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
header('Cache-Control: no-store');

$admin = $_SESSION['admin'] ?? null;
$error = null;
$notice = $_SESSION['notice'] ?? null;
unset($_SESSION['notice']);
$e = [Http::class, 'e'];

function redirect(string $to, ?string $notice = null): never
{
    if ($notice) {
        $_SESSION['notice'] = $notice;
    }
    header("Location: $to");
    exit;
}

function need(?array $admin, string $role): void
{
    if (!AdminAuth::can($admin, $role)) {
        throw new UserError('You do not have permission for this action.', 403);
    }
}

function recordOrFail(string $ref): array
{
    return Forms::byRef($ref) ?? throw new UserError('Record not found.', 404);
}

function streamPdf(string $pdf, string $name): never
{
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $name . '"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

// ---------- POST actions ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Http::checkCsrf($_POST['csrf'] ?? null);
        $do = (string) ($_POST['do'] ?? '');
        if ($do === 'login') {
            $user = AdminAuth::login((string) ($_POST['username'] ?? ''), (string) ($_POST['password'] ?? ''), (string) ($_POST['code'] ?? ''));
            session_regenerate_id(true);
            $_SESSION['admin'] = $user;
            redirect('?a=search');
        }
        need($admin, 'operator');
        $ref = (string) ($_POST['ref'] ?? '');
        switch ($do) {
            case 'logout':
                $_SESSION = [];
                session_regenerate_id(true);
                redirect('?');
            case 'pdf':
                $record = recordOrFail($ref);
                $pdf = Fulfilment::generate($record, 'admin');
                Audit::log('admin', $admin['id'], 'admin.pdf', 'record', $ref);
                streamPdf($pdf, Fulfilment::filename($record));
            case 'email':
                $record = recordOrFail($ref);
                Fulfilment::requireActive($record);
                $sent = Fulfilment::emailCopy($record);
                Audit::log('admin', $admin['id'], 'admin.email_resend', 'record', $ref, $sent ? 'ok' : 'failed');
                redirect('?a=record&ref=' . urlencode($ref), $sent ? 'Email sent.' : 'Email not sent (customer did not opt in, or delivery failed).');
            case 'reconcile':
                $record = recordOrFail($ref);
                $n = 0;
                foreach (Db::all('SELECT rzp_order_id FROM payments WHERE record_id = ?', [$record['id']]) as $p) {
                    foreach (Razorpay::orderPayments($p['rzp_order_id']) as $payment) {
                        Payments::apply($payment, 'admin_reconcile');
                        $n++;
                    }
                }
                Audit::log('admin', $admin['id'], 'admin.reconcile', 'record', $ref, 'ok', ['payments' => $n]);
                redirect('?a=record&ref=' . urlencode($ref), "Reconciled $n payment(s) with Razorpay.");
            case 'correct':
                need($admin, 'admin');
                $values = array_intersect_key((array) ($_POST['values'] ?? []), FormSchema::FIELDS);
                $values = array_map(fn ($v) => trim((string) $v) === '' ? null : (string) $v, $values);
                Forms::adminCorrect(recordOrFail($ref), $values, (string) ($_POST['reason'] ?? ''), $admin['id']);
                redirect('?a=record&ref=' . urlencode($ref), 'Correction saved. The previous version is kept.');
            case 'purge':
                need($admin, 'admin');
                if (($_POST['confirm'] ?? '') !== 'DELETE') {
                    throw new UserError('Type DELETE to confirm.');
                }
                Forms::purge(recordOrFail($ref), 'admin', $admin['id']);
                redirect('?a=record&ref=' . urlencode($ref), 'Personal details deleted.');
            default:
                throw new UserError('Unknown action.');
        }
    } catch (UserError $ex) {
        $error = $ex->getMessage() . ($ex->fields ? ' ' . implode(' ', array_map(fn ($k, $v) => is_string($v) ? "$k: $v" : '', array_keys($ex->fields), $ex->fields)) : '');
    }
}

// ---------- GET views ----------
$view = $admin ? (string) ($_GET['a'] ?? 'search') : 'login';
$csrf = Http::csrfToken();
ob_start();
try {
    if ($view === 'login') { ?>
        <h2>Staff sign in</h2>
        <form method="post" class="card narrowcard">
            <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="do" value="login">
            <div class="field"><label for="u">Username</label><input id="u" name="username" autocomplete="username" required></div>
            <div class="field"><label for="p">Password</label><input id="p" name="password" type="password" autocomplete="current-password" required></div>
            <div class="field"><label for="c">Authenticator code</label><input id="c" name="code" inputmode="numeric" autocomplete="one-time-code" required></div>
            <button class="btn primary">Sign in</button>
        </form>
    <?php } elseif ($view === 'calibrate') {
        need($admin, 'admin');
        Audit::log('admin', $admin['id'], 'admin.calibrate');
        streamPdf(Pdf::render(FormSchema::printable(FormSchema::SAMPLE), true), 'calibration.pdf');
    } elseif ($view === 'record') {
        $ref = (string) ($_GET['ref'] ?? '');
        $record = recordOrFail($ref);
        Audit::log('admin', $admin['id'], 'admin.record.view', 'record', $ref);
        $contact = Customers::contact((int) $record['customer_id']);
        $data = $record['data_enc'] !== null ? Forms::data($record) : null;
        $entitlement = Fulfilment::entitlement((int) $record['id']);
        $payments = Db::all('SELECT * FROM payments WHERE record_id = ? ORDER BY id', [$record['id']]);
        $jobs = Db::all('SELECT * FROM document_jobs WHERE record_id = ? ORDER BY id DESC LIMIT 10', [$record['id']]);
        $emails = Db::all('SELECT * FROM email_delivery_logs WHERE record_id = ? ORDER BY id DESC LIMIT 10', [$record['id']]);
        $versions = (int) Db::one('SELECT COUNT(*) n FROM birth_form_record_versions WHERE record_id = ?', [$record['id']])['n'];
        $printable = $data ? FormSchema::printable($data['values']) : [];
        ?>
        <p><a href="?a=search">← Search</a></p>
        <h2>Record <code><?= $e($ref) ?></code> <span class="badge status-<?= $e($record['status']) ?>"><?= $e($record['status']) ?></span></h2>
        <p class="muted">Created <?= $e($record['created_at']) ?> · template <?= $e($record['template_version']) ?> · data version <?= (int) $record['data_version'] ?> (<?= $versions ?> earlier kept)
            · details deleted after <?= $e($record['purge_after']) ?> · customer <?= $e($contact['mobile'] ? Crypto::maskMobile($contact['mobile']) : 'deleted') ?>,
            <?= $e($contact['email'] ? Crypto::maskEmail($contact['email']) : '') ?></p>
        <p>Entitlement: <strong><?= $e($entitlement['status'] ?? 'none (unpaid)') ?></strong> · confirmed: <?= $record['confirmed_hash'] ? 'yes, ' . $e($record['confirmed_at']) : 'no' ?></p>

        <div class="card">
            <h3>Form values</h3>
            <?php if (!$data): ?><p class="muted">Details deleted under the retention policy.</p><?php else: ?>
            <table class="review"><tbody>
            <?php foreach (FormSchema::FIELDS as $k => $f): $m = $data['meta'][$k] ?? null; ?>
                <tr><th><?= $e($f['label']) ?></th><td class="printed"><?= $e($printable[$k] ?? '—') ?>
                    <?php if ($m): ?><span class="badge"><?= $e($m['origin']) ?><?= !empty($m['needs_review']) ? ' · needs review' : '' ?></span><?php endif; ?></td></tr>
            <?php endforeach; ?>
                <tr><th>Date in words</th><td class="printed"><?= $e($printable['birth_date_words'] ?? '—') ?></td></tr>
            </tbody></table><?php endif; ?>
            <form method="post" class="actions">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="ref" value="<?= $e($ref) ?>">
                <button class="btn primary" name="do" value="pdf" formtarget="_blank">Regenerate PDF (download / print)</button>
                <button class="btn ghost" name="do" value="email">Resend email copy</button>
                <button class="btn ghost" name="do" value="reconcile">Reconcile with Razorpay</button>
            </form>
        </div>

        <div class="card">
            <h3>Payments</h3>
            <table class="review"><tbody>
            <?php foreach ($payments as $p): ?>
                <tr><th><?= $e($p['rzp_order_id']) ?></th><td><?= $e($p['rzp_payment_id'] ?? '—') ?> · ₹<?= number_format($p['amount_paise'] / 100, 2) ?> · <strong><?= $e($p['status']) ?></strong> · verified <?= $e($p['verified_at'] ?? '—') ?></td></tr>
            <?php endforeach; if (!$payments): ?><tr><td class="muted">No orders yet.</td></tr><?php endif; ?>
            </tbody></table>
            <p class="muted small">A payment can only become “captured” from Razorpay's own data (checkout verification, signed webhook or reconciliation), never by hand.</p>
            <h3>PDF generations</h3>
            <ul class="small-list"><?php foreach ($jobs as $j): ?><li><?= $e($j['created_at']) ?> · <?= $e($j['requested_by']) ?> · <?= $e($j['status']) ?> <?= $e($j['last_error_code'] ?? '') ?></li><?php endforeach; ?></ul>
            <h3>Emails</h3>
            <ul class="small-list"><?php foreach ($emails as $m): ?><li><?= $e($m['created_at']) ?> · <?= $e($m['destination_masked']) ?> · <?= $e($m['status']) ?> (<?= (int) $m['attempts'] ?> attempts) <?= $e($m['error_code'] ?? '') ?></li><?php endforeach; ?></ul>
        </div>

        <?php if ($data && AdminAuth::can($admin, 'admin')): ?>
        <div class="card">
            <h3>Correct details</h3>
            <p class="muted">Only when the customer asked. English values only, exactly as the customer gives them. The previous version is kept and this is audit-logged.</p>
            <form method="post">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="ref" value="<?= $e($ref) ?>"><input type="hidden" name="do" value="correct">
                <div class="fields">
                <?php foreach (FormSchema::FIELDS as $k => $f): ?>
                    <div class="field<?= $f['type'] === 'address' ? ' wide' : '' ?>"><label for="v-<?= $e($k) ?>"><?= $e($f['label']) ?></label>
                    <input id="v-<?= $e($k) ?>" name="values[<?= $e($k) ?>]" value="<?= $e($data['values'][$k] ?? '') ?>"></div>
                <?php endforeach; ?>
                </div>
                <div class="field"><label for="reason">Reason (required)</label><input id="reason" name="reason" required maxlength="255"></div>
                <button class="btn primary">Save correction</button>
            </form>
            <h3>Delete personal details now</h3>
            <form method="post" class="actions">
                <input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="ref" value="<?= $e($ref) ?>"><input type="hidden" name="do" value="purge">
                <input name="confirm" placeholder="Type DELETE" aria-label="Type DELETE to confirm" style="max-width:200px">
                <button class="btn ghost">Delete details</button>
            </form>
        </div>
        <?php endif;
    } else {
        $type = (string) ($_GET['type'] ?? 'mobile');
        $q = trim((string) ($_GET['q'] ?? ''));
        $rows = [];
        if ($q !== '') {
            $rows = match ($type) {
                'mobile' => ($ids = Customers::idsByMobile($q))
                    ? Db::all('SELECT r.* FROM birth_form_records r WHERE r.customer_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY r.id DESC LIMIT 100', $ids) : [],
                'ref' => Db::all('SELECT * FROM birth_form_records WHERE public_ref = ?', [$q]),
                'order' => Db::all('SELECT r.* FROM birth_form_records r JOIN payments p ON p.record_id = r.id WHERE p.rzp_order_id = ?', [$q]),
                'payment' => Db::all('SELECT r.* FROM birth_form_records r JOIN payments p ON p.record_id = r.id WHERE p.rzp_payment_id = ?', [$q]),
                default => [],
            };
            Audit::log('admin', $admin['id'], 'admin.search', null, null, 'ok', ['type' => $type, 'results' => count($rows)]);
        }
        ?>
        <h2>Find a record</h2>
        <form method="get" class="card actions">
            <input type="hidden" name="a" value="search">
            <label class="sr" for="type">Search by</label>
            <select id="type" name="type" style="max-width:200px">
                <?php foreach (['mobile' => 'Mobile number', 'ref' => 'Record reference', 'order' => 'Razorpay order ID', 'payment' => 'Razorpay payment ID'] as $k => $label): ?>
                    <option value="<?= $k ?>" <?= $k === $type ? 'selected' : '' ?>><?= $label ?></option>
                <?php endforeach; ?>
            </select>
            <label class="sr" for="q">Search</label>
            <input id="q" name="q" value="<?= $e($q) ?>" style="max-width:320px" autocomplete="off">
            <button class="btn primary">Search</button>
            <?php if (AdminAuth::can($admin, 'admin')): ?><a class="btn ghost" href="?a=calibrate" target="_blank">Calibration PDF</a><?php endif; ?>
        </form>
        <?php if ($q !== ''): ?>
            <p class="muted"><?= count($rows) ?> record(s). One mobile number can have several customers and forms.</p>
            <table class="review"><tbody>
            <?php foreach ($rows as $r): $ent = Fulfilment::entitlement((int) $r['id']); ?>
                <tr><th><a href="?a=record&amp;ref=<?= $e($r['public_ref']) ?>"><code><?= $e($r['public_ref']) ?></code></a></th>
                    <td><?= $e($r['status']) ?> · created <?= $e($r['created_at']) ?> · entitlement <?= $e($ent['status'] ?? 'none') ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        <?php endif;
    }
} catch (UserError $ex) {
    $error = $ex->getMessage();
}
$body = ob_get_clean();
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title>Admin · Birth declaration</title>
<link rel="stylesheet" href="../assets/app.css">
<style>.sr{position:absolute;left:-999px}.narrowcard{max-width:420px}main.wrap{max-width:1000px}code{font-size:.9em}</style>
</head>
<body>
<header class="topbar"><div class="wrap topbar-inner">
    <span class="brand"><span class="brand-mark">✦</span>Admin</span>
    <?php if ($admin): ?>
        <span class="chip"><?= $e($admin['username']) ?> · <?= $e($admin['role']) ?></span>
        <form method="post" style="margin-left:auto"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><button class="link" name="do" value="logout">Sign out</button></form>
    <?php endif; ?>
</div></header>
<main class="wrap" style="padding-top:24px">
    <?php if ($notice): ?><div class="note" role="status"><?= $e($notice) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="flash" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?= $body ?>
</main>
</body>
</html>
