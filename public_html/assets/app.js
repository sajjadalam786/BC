'use strict';
// Customer single-page app. All data is rendered with textContent (never innerHTML) so form values cannot inject markup.
(() => {
  const $ = (id) => document.getElementById(id);
  const SCHEMA = JSON.parse($('schema').textContent);
  const CSRF = document.querySelector('meta[name="csrf-token"]').content;
  const VIEWS = ['login', 'home', 'form', 'review', 'done'];
  const ORIGIN_LABEL = { manual: 'Typed by you', ai_mapped: 'Read from document', mcp: 'Added by AI assistant', admin: 'Corrected by support' };
  let session = null;
  let form = null;
  const reviewed = new Set();

  function el(tag, attrs = {}, ...children) {
    const node = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs)) {
      if (k === 'class') node.className = v;
      else if (k.startsWith('on')) node.addEventListener(k.slice(2), v);
      else if (v === true) node.setAttribute(k, '');
      else if (v !== false && v != null) node.setAttribute(k, v);
    }
    for (const c of children.flat()) if (c != null) node.append(c instanceof Node ? c : document.createTextNode(String(c)));
    return node;
  }

  async function api(action, payload = {}, files = null) {
    let body;
    const headers = { 'X-CSRF-Token': CSRF };
    if (files) {
      body = new FormData();
      body.append('action', action);
      for (const [k, v] of Object.entries(payload)) body.append(k, v);
      for (const f of files) body.append('files[]', f);
    } else {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify({ action, ...payload });
    }
    let res;
    try {
      res = await fetch('api.php', { method: 'POST', headers, body, credentials: 'same-origin' });
    } catch {
      throw Object.assign(new Error('Network problem. Please check your connection and try again.'), { fields: {} });
    }
    const data = await res.json().catch(() => ({ ok: false, error: 'Unexpected server response.' }));
    if (!data.ok) {
      if (res.status === 401 && action !== 'otp_verify') { session = null; show('login'); }
      throw Object.assign(new Error(data.error || 'Something went wrong.'), { fields: data.fields || {}, status: res.status });
    }
    return data;
  }

  function flash(message) {
    const f = $('flash');
    f.textContent = message || '';
    f.hidden = !message;
    if (message) f.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  function toast(message) {
    const t = $('toast');
    t.textContent = message;
    t.hidden = false;
    clearTimeout(toast.timer);
    toast.timer = setTimeout(() => { t.hidden = true; }, 5000);
  }

  async function busy(button, fn) {
    if (button) { button.disabled = true; button.setAttribute('aria-busy', 'true'); }
    flash('');
    try { return await fn(); } catch (e) { flash(e.message); throw e; } finally {
      if (button) { button.disabled = false; button.removeAttribute('aria-busy'); }
    }
  }

  function show(view) {
    for (const v of VIEWS) $('view-' + v).hidden = v !== view;
    $('logout').hidden = !(session && session.loggedIn);
    const heading = $('view-' + view).querySelector('h2');
    if (heading) heading.focus({ preventScroll: true });
    $('view-' + view).scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  const money = (paise) => '₹' + (paise / 100).toLocaleString('en-IN');
  const statusLabel = { draft: 'Draft', confirmed: 'Ready to pay', paid: 'Paid', fulfilled: 'Paid · downloaded' };

  // ---------- Sign in ----------
  $('form-otp-send').addEventListener('submit', (ev) => {
    ev.preventDefault();
    const btn = ev.submitter;
    clearErrors(['mobile', 'email']);
    busy(btn, async () => {
      const r = await api('otp_send', { mobile: $('mobile').value, email: $('email').value });
      $('sent-to').textContent = r.email;
      $('form-otp-send').hidden = true;
      $('form-otp-verify').hidden = false;
      $('code').focus();
    }).catch((e) => showErrors(e.fields));
  });

  $('form-otp-verify').addEventListener('submit', (ev) => {
    ev.preventDefault();
    clearErrors(['code']);
    busy(ev.submitter, async () => {
      session = await api('otp_verify', { code: $('code').value });
      $('form-otp-verify').hidden = true;
      $('form-otp-send').hidden = false;
      $('code').value = '';
      await afterLogin();
    }).catch((e) => showErrors(e.fields));
  });

  $('otp-back').addEventListener('click', () => { $('form-otp-verify').hidden = true; $('form-otp-send').hidden = false; });
  $('logout').addEventListener('click', async () => { await api('logout'); session = { loggedIn: false }; form = null; show('login'); });

  function clearErrors(keys) { for (const k of keys) { const e = $('err-' + k); if (e) e.textContent = ''; } }
  function showErrors(fields) { for (const [k, msg] of Object.entries(fields || {})) { const e = $('err-' + k); if (e) e.textContent = msg; } }

  // ---------- Dashboard ----------
  function renderHome() {
    $('who').textContent = session.email;
    for (const [id, key] of [['t-processing', 'processing'], ['t-ai', 'ai_upload'], ['t-email', 'email_copy'], ['t-mcp', 'mcp']]) $(id).textContent = session.consent_text[key];
    const list = $('records');
    list.replaceChildren();
    if (!session.records.length) list.append(el('li', { class: 'muted' }, 'No forms yet.'));
    for (const r of session.records) {
      list.append(el('li', { class: 'record' },
        el('div', {}, el('strong', {}, r.child_name || 'Untitled draft'), el('span', { class: 'muted' }, ' · started ' + r.created_at.slice(0, 10))),
        el('span', { class: 'badge status-' + r.status }, statusLabel[r.status] || r.status),
        el('span', { class: 'row-actions' },
          el('button', { class: 'btn small', type: 'button', onclick: (e) => busy(e.currentTarget, () => openForm(r.ref)) }, 'Open'),
          ['draft', 'confirmed'].includes(r.status)
            ? el('button', { class: 'btn small ghost', type: 'button', onclick: (e) => busy(e.currentTarget, () => deleteDraft(r.ref)) }, 'Delete')
            : null)));
    }
    show('home');
  }

  async function deleteDraft(ref) {
    if (!window.confirm('Delete this draft and its details?')) return;
    await api('draft_delete', { ref });
    session = await api('session');
    renderHome();
  }

  $('new-form').addEventListener('click', (ev) => busy(ev.currentTarget, async () => {
    if (!$('c-processing').checked) throw new Error('Please tick the first box to continue.');
    const r = await api('draft_create', { consent: { processing: true, ai_upload: $('c-ai').checked, email_copy: $('c-email').checked } });
    form = r.form;
    reviewed.clear();
    renderForm();
  }));

  $('mcp-create').addEventListener('click', (ev) => busy(ev.currentTarget, async () => {
    const r = await api('mcp_token_create', { consent: $('c-mcp').checked });
    const out = $('mcp-out');
    out.replaceChildren(
      el('p', {}, 'Endpoint: ', el('code', {}, r.endpoint)),
      el('p', {}, 'Token (shown once, valid ' + r.expires_in_hours + ' hours): ', el('code', {}, r.token)),
      el('p', { class: 'muted' }, 'Add it to your assistant as an HTTP MCP server with the header "Authorization: Bearer <token>".'));
    out.hidden = false;
  }));
  $('mcp-revoke').addEventListener('click', (ev) => busy(ev.currentTarget, async () => { await api('mcp_token_revoke'); $('mcp-out').hidden = true; toast('All assistant tokens revoked.'); }));

  for (const b of document.querySelectorAll('[data-go]')) {
    b.addEventListener('click', () => {
      if (b.dataset.go === 'home') api('session').then((s) => { session = s; renderHome(); });
      else renderForm();
    });
  }

  // ---------- Form ----------
  async function openForm(ref) {
    form = (await api('draft_get', { ref })).form;
    reviewed.clear();
    route();
  }

  function route() {
    if (form.paid && form.confirmed) renderDone();
    else if (form.status === 'confirmed') renderReview();
    else renderForm();
  }

  function renderForm() {
    $('upload-panel').hidden = !form.consents.ai_upload;
    const box = $('fields');
    box.replaceChildren();
    for (const [key, f] of Object.entries(SCHEMA)) box.append(fieldNode(key, f));
    $('save-state').textContent = '';
    show('form');
  }

  function fieldNode(key, f) {
    const value = form.values[key] ?? '';
    const meta = form.meta[key];
    const conflict = form.conflicts[key];
    const id = 'f-' + key;
    const describedBy = ['hint-' + key, 'err-' + key].join(' ');
    let input;
    if (f.type === 'enum') {
      input = el('select', { id, name: key, 'aria-describedby': describedBy }, el('option', { value: '' }, 'Choose…'),
        f.options.map((o) => el('option', { value: o, selected: o === value }, o)));
    } else if (f.type === 'address') {
      input = el('textarea', { id, name: key, rows: 2, maxlength: f.max, 'aria-describedby': describedBy, autocomplete: 'off' });
      input.value = value;
    } else {
      input = el('input', { id, name: key, value, maxlength: f.max || 10, 'aria-describedby': describedBy, autocomplete: 'off', spellcheck: 'false',
        placeholder: f.type === 'date' ? 'DD-MM-YYYY' : '', inputmode: f.type === 'date' ? 'numeric' : null });
    }
    const wrap = el('div', { class: 'field' + (meta && meta.needs_review ? ' flagged' : '') + (f.type === 'address' ? ' wide' : '') },
      el('label', { for: id }, f.label, f.required ? el('span', { class: 'req', 'aria-hidden': 'true' }, ' *') : null,
        meta ? el('span', { class: 'badge origin' }, ORIGIN_LABEL[meta.origin] || meta.origin,
          meta.origin === 'ai_mapped' && meta.confidence ? ' · ' + Math.round(meta.confidence * 100) + '%' : '') : null),
      input,
      el('p', { class: 'hint', id: 'hint-' + key }, f.hint || ''),
      el('p', { class: 'err', id: 'err-' + key }));

    if (f.uppercase) {
      const preview = el('p', { class: 'hint caps' });
      const update = () => { preview.textContent = input.value.trim() ? 'Will print as: ' + input.value.trim().toUpperCase() : ''; };
      input.addEventListener('input', update);
      update();
      wrap.append(preview);
    }
    if (conflict) {
      const group = el('fieldset', { class: 'conflict' }, el('legend', {}, 'Your documents disagree. Which is correct?'));
      conflict.forEach((c, i) => group.append(el('label', { class: 'check' },
        el('input', { type: 'radio', name: 'conflict-' + key, value: c.value, onchange: () => { input.value = c.value; input.dispatchEvent(new Event('input')); reviewed.add(key); } }),
        ' ' + c.value + ' ', el('span', { class: 'muted' }, '(' + c.source + ')'))));
      wrap.append(group);
    } else if (meta && meta.needs_review) {
      const tick = el('input', { type: 'checkbox', onchange: (e) => (e.target.checked ? reviewed.add(key) : reviewed.delete(key)) });
      wrap.append(el('div', { class: 'review-flag' },
        el('p', {}, '⚠ ', meta.reason || 'Please check this value.'),
        el('label', { class: 'check' }, tick, " I've checked this value against the document")));
    }
    input.addEventListener('input', () => { if (!conflict) reviewed.add(key); });
    return wrap;
  }

  $('form-fields').addEventListener('submit', (ev) => {
    ev.preventDefault();
    const values = {};
    for (const key of Object.keys(SCHEMA)) {
      const v = $('f-' + key).value;
      values[key] = v.trim() === '' ? null : v;
    }
    for (const key of Object.keys(SCHEMA)) $('err-' + key).textContent = '';
    busy(ev.submitter, async () => {
      // Editing a flagged field counts as checking it; untouched flagged fields need the tick.
      const r = await api('draft_save', { ref: form.ref, values, reviewed: [...reviewed] });
      form = r.form;
      reviewed.clear();
      const i = form.issues;
      if (i.ready) { renderReview(); return; }
      renderForm();
      const msgs = [];
      if (i.missing.length) msgs.push('Please fill: ' + i.missing.map((k) => SCHEMA[k].label).join(', ') + '.');
      if (i.needs_review.length) msgs.push('Please check and tick: ' + i.needs_review.map((k) => SCHEMA[k].label).join(', ') + '.');
      if (i.conflicts.length) msgs.push('Please choose the correct value for: ' + i.conflicts.map((k) => SCHEMA[k].label).join(', ') + '.');
      for (const k of i.missing) $('err-' + k).textContent = 'Required.';
      flash('Saved. ' + msgs.join(' '));
    }).catch((e) => { showErrors(e.fields); });
  });

  $('extract').addEventListener('click', (ev) => {
    const files = $('files').files;
    if (!files.length) { flash('Please choose at least one file.'); return; }
    ev.currentTarget.textContent = 'Reading… this can take up to a minute';
    const btn = ev.currentTarget;
    busy(btn, async () => {
      const r = await api('extract', { ref: form.ref }, files);
      form = r.form;
      $('files').value = '';
      renderForm();
      toast('Details added. Please check every highlighted field.');
    }).catch(() => {}).finally(() => { btn.textContent = 'Read my documents'; });
  });

  // ---------- Review & pay ----------
  function renderReview() {
    const rows = $('review-rows');
    rows.replaceChildren();
    const labels = { ...Object.fromEntries(Object.entries(SCHEMA).map(([k, f]) => [k, f.label])), birth_date_words: 'Date of birth in words' };
    const order = ['child_name', 'birth_date', 'birth_date_words', ...Object.keys(SCHEMA).filter((k) => !['child_name', 'birth_date'].includes(k))];
    for (const key of order) {
      const v = form.printable[key];
      rows.append(el('tr', {}, el('th', { scope: 'row' }, labels[key]), el('td', { class: v ? 'printed' : 'muted' }, v || 'Left blank (write by hand if needed)')));
    }
    $('confirm-check').checked = false;
    show('review');
  }

  $('pay').addEventListener('click', (ev) => busy(ev.currentTarget, async () => {
    if (!$('confirm-check').checked) throw new Error('Please tick the box to confirm the details are correct.');
    if (form.status !== 'confirmed' || !form.confirmed) form = (await api('confirm', { ref: form.ref })).form;
    if (form.paid) { renderDone(); return; }
    const order = await api('order_create', { ref: form.ref });
    await loadCheckout();
    await new Promise((resolve, reject) => {
      const rzp = new window.Razorpay({
        key: order.key_id, order_id: order.order_id, amount: order.amount, currency: order.currency, name: order.name,
        description: 'Birth declaration form preparation', prefill: order.prefill, theme: { color: '#2d3a8c' },
        handler: (resp) => verifyPayment(resp).then(resolve, reject),
        modal: { ondismiss: () => reject(new Error('Payment was not completed. You can try again when ready.')) },
      });
      rzp.on('payment.failed', () => toast('The payment failed. You can try again.'));
      rzp.open();
    });
  }).catch(() => {}));

  function loadCheckout() {
    if (window.Razorpay) return Promise.resolve();
    return new Promise((resolve, reject) => {
      document.head.append(el('script', { src: 'https://checkout.razorpay.com/v1/checkout.js', onload: resolve,
        onerror: () => reject(new Error('Could not load the payment window. Please check your connection.')) }));
    });
  }

  async function verifyPayment(resp) {
    const r = await api('payment_verify', { ref: form.ref, ...resp });
    form = r.form;
    // The webhook may confirm a moment later: poll briefly instead of asking the customer to pay again.
    for (let i = 0; !form.paid && i < 10; i++) {
      await new Promise((ok) => setTimeout(ok, 3000));
      form = (await api('draft_get', { ref: form.ref })).form;
    }
    if (!form.paid) throw new Error('We are still confirming your payment with Razorpay. Do not pay again. Refresh this page in a few minutes.');
    renderDone();
  }

  // ---------- Done ----------
  function renderDone() {
    $('done-text').hidden = false;
    show('done');
  }

  async function pdfUrl() { return (await api('pdf_link', { ref: form.ref })).url; }
  $('download').addEventListener('click', (ev) => busy(ev.currentTarget, async () => { window.location.href = await pdfUrl(); }).catch(() => {}));
  $('print').addEventListener('click', (ev) => {
    const tab = window.open('', '_blank');
    busy(ev.currentTarget, async () => {
      const url = await pdfUrl();
      if (tab) tab.location.href = url; else window.location.href = url;
      toast('In the print dialog choose A4 and scale 100% / “Actual size”.');
    }).catch(() => { if (tab) tab.close(); });
  });
  $('email-copy').addEventListener('click', (ev) => busy(ev.currentTarget, async () => { await api('email_copy', { ref: form.ref }); toast('Sent. Check your inbox (and spam folder).'); }).catch(() => {}));

  // ---------- Start ----------
  async function afterLogin() {
    const ref = new URLSearchParams(window.location.search).get('ref');
    if (ref) {
      history.replaceState(null, '', window.location.pathname);
      try { await openForm(ref); return; } catch { /* fall through to dashboard */ }
    }
    renderHome();
  }

  api('session').then((s) => {
    session = s;
    if (s.loggedIn) afterLogin(); else show('login');
  }).catch((e) => flash(e.message));
})();
