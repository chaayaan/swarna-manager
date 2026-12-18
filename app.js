/* Swarna Manager — UI script. The calculation mirrors weight_helper.php */
(() => {
  const GRAM_PER_VORI = 11.664, POINT_PER_VORI = 960, POINT_PER_ANA = 60, POINT_PER_ROTI = 10;

  const toGram = (v, a, r, p) =>
    ((+v || 0) * POINT_PER_VORI + (+a || 0) * POINT_PER_ANA + (+r || 0) * POINT_PER_ROTI + (+p || 0)) * GRAM_PER_VORI / POINT_PER_VORI;

  const traditional = (g) => {
    let p = Math.round(g / GRAM_PER_VORI * POINT_PER_VORI);
    const v = Math.floor(p / 960); p %= 960;
    const a = Math.floor(p / 60);  p %= 60;
    const r = Math.floor(p / 10);  p %= 10;
    const parts = [];
    if (v) parts.push(v + ' Vori'); if (a) parts.push(a + ' Ana');
    if (r) parts.push(r + ' Roti'); if (p) parts.push(p + ' Point');
    return parts.length ? parts.join(' ') : '0 Vori';
  };
  const money = (n) => n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  const round2 = (n) => Math.round(n * 100) / 100;

  // ---------- Item rows: add / remove ----------
  document.querySelectorAll('[data-items]').forEach((box) => {
    const list = box.querySelector('[data-items-list]');
    const tpl = box.querySelector('template');
    let counter = parseInt(box.dataset.next || list.children.length, 10);

    const renumber = () => {
      const rows = list.querySelectorAll('[data-row]');
      rows.forEach((r, i) => {
        r.querySelector('.no').textContent = i + 1;
        const rm = r.querySelector('[data-remove-row]');
        if (rm) rm.style.visibility = rows.length > 1 ? 'visible' : 'hidden';
      });
    };
    box.querySelector('[data-add-row]')?.addEventListener('click', () => {
      const html = tpl.innerHTML.replaceAll('__i__', counter++);
      list.insertAdjacentHTML('beforeend', html);
      const row = list.lastElementChild;
      row.classList.add('added');
      // copy price per vori from previous row for speed
      const prev = row.previousElementSibling?.querySelector('[data-f="ppv"]');
      if (prev && prev.value) row.querySelector('[data-f="ppv"]').value = prev.value;
      renumber();
      row.querySelector('input:not([type=hidden]), select')?.focus();
      box.closest('form')?.dispatchEvent(new Event('input'));
    });
    list.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-remove-row]');
      if (!btn) return;
      if (list.querySelectorAll('[data-row]').length <= 1) return;
      btn.closest('[data-row]').remove();
      renumber();
      box.closest('form')?.dispatchEvent(new Event('input'));
    });
    renumber();
  });

  // ---------- Live calculation ----------
  document.querySelectorAll('form[data-calc]').forEach((form) => {
    const set = (key, val) => form.querySelectorAll(`[data-out="${key}"]`).forEach((el) => (el.textContent = val));

    const run = () => {
      let gold = 0, making = 0, gram = 0, count = 0;
      form.querySelectorAll('[data-row]').forEach((row) => {
        const f = (k) => row.querySelector(`[data-f="${k}"]`);
        const n = (k) => parseFloat(f(k)?.value) || 0;
        let g;
        const stock = f('stock');
        if (stock) {
          const opt = stock.selectedOptions[0];
          const per = parseFloat(opt?.dataset.weight || 0);
          const qty = Math.max(1, parseInt(f('qty')?.value || 1, 10));
          if (opt?.dataset.available && f('qty')) f('qty').max = opt.dataset.available;
          g = per * qty;
          row.querySelectorAll('[data-row-out="karat"]').forEach((el) => (el.textContent = opt?.dataset.karat || '—'));
        } else {
          const w = (k) => row.querySelector(`[data-w="${k}"]`)?.value;
          g = toGram(w('vori'), w('ana'), w('roti'), w('point'));
        }
        const lineGold = round2(g / GRAM_PER_VORI * n('ppv'));
        const lineMaking = n('making');
        row.querySelectorAll('[data-out="gram"]').forEach((el) => (el.textContent = g.toFixed(3)));
        row.querySelectorAll('[data-row-out="weight"]').forEach((el) => (el.textContent = g ? traditional(g) + ' · ' + g.toFixed(3) + ' g' : '—'));
        row.querySelectorAll('[data-row-out="total"]').forEach((el) => (el.textContent = money(lineGold + lineMaking)));
        if (g > 0) count++;
        gram += g; gold += lineGold; making += lineMaking;
      });

      const num = (name) => parseFloat(form.querySelector(`[name="${name}"]`)?.value) || 0;
      const discount = num('discount');
      const total = Math.max(0, round2(gold + making - discount));
      const paid = form.querySelector('[name="paid_amount"]') ? num('paid_amount') : parseFloat(form.dataset.paid || 0);

      set('count', count);
      set('weight_text', gram ? traditional(gram) + ' (' + gram.toFixed(3) + ' g)' : '—');
      set('subtotal', money(gold));
      set('making', money(making));
      set('discount', money(discount));
      set('total', money(total));
      set('paid', money(paid));
      set('due', money(Math.max(0, total - paid)));
    };
    form.addEventListener('input', run);
    form.addEventListener('change', run);
    run();
  });

  // Standalone weight boxes (stock form)
  document.querySelectorAll('.weight-grid').forEach((grid) => {
    const form = grid.closest('form');
    if (!form || form.hasAttribute('data-calc')) return;
    const upd = () => {
      const g = toGram(...['vori', 'ana', 'roti', 'point'].map((k) => grid.querySelector(`[data-w="${k}"]`).value));
      form.querySelectorAll('[data-out="gram"]').forEach((el) => (el.textContent = g.toFixed(3)));
    };
    grid.addEventListener('input', upd); upd();
  });

  // ---------- Customer picker fills fields ----------
  document.querySelectorAll('[data-customer-select]').forEach((sel) => {
    sel.addEventListener('change', () => {
      const o = sel.selectedOptions[0];
      ['customer_name', 'phone', 'address'].forEach((k) => {
        const input = sel.form.querySelector(`[name="${k}"]`);
        if (input) input.value = o.dataset[k] ?? '';
      });
      toggleSave();
    });

    // "Save to customer list" only makes sense for a new customer
    const save = sel.form.querySelector('[data-save-customer]');
    function toggleSave() {
      if (!save) return;
      const isNew = sel.value === '0';
      save.hidden = !isNew;
      if (!isNew) save.querySelector('input').checked = false;
    }
    toggleSave();

    // Searchable combobox (select stays as the hidden form value)
    const opts = [...sel.options];
    const wrap = document.createElement('div');
    wrap.className = 'combo';
    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'combo-input';
    input.autocomplete = 'off';
    input.placeholder = 'Search by name or phone…';
    const list = document.createElement('ul');
    list.className = 'combo-list';
    list.hidden = true;
    const reset = document.createElement('button');
    reset.type = 'button';
    reset.className = 'combo-reset';
    reset.title = 'Reset customer';
    reset.innerHTML = '<i class="bi bi-x-lg"></i>';
    sel.hidden = true;
    sel.parentNode.insertBefore(wrap, sel);
    wrap.append(input, reset, list, sel);

    // Reset: back to "new customer" with empty fields
    reset.addEventListener('click', () => {
      sel.value = '0';
      sel.dispatchEvent(new Event('change'));
      input.value = '';
      list.hidden = true;
      const save = sel.form.querySelector('[data-save-customer] input');
      if (save) save.checked = false;
      input.focus();
    });

    let active = -1;
    const label = (o) => o.textContent.trim();
    const showSelected = () => { input.value = sel.value !== '0' ? label(sel.selectedOptions[0]) : ''; };
    const render = () => {
      const q = input.value.trim().toLowerCase();
      list.innerHTML = '';
      const matches = opts.filter((o) => o.value === '0' || label(o).toLowerCase().includes(q));
      matches.forEach((o) => {
        const li = document.createElement('li');
        li.textContent = label(o);
        li.dataset.value = o.value;
        if (o.value === '0') li.className = 'combo-new';
        list.appendChild(li);
      });
      if (matches.length === 1 && q) {
        const li = document.createElement('li');
        li.className = 'combo-empty';
        li.textContent = 'No matching customer';
        list.appendChild(li);
      }
      active = -1;
      list.hidden = false;
    };
    const choose = (value) => {
      sel.value = value;
      sel.dispatchEvent(new Event('change'));
      showSelected();
      list.hidden = true;
    };
    const highlight = (i) => {
      const items = [...list.querySelectorAll('li[data-value]')];
      if (!items.length) return;
      active = (i + items.length) % items.length;
      items.forEach((li, j) => li.classList.toggle('active', j === active));
      items[active].scrollIntoView({ block: 'nearest' });
    };

    showSelected();
    input.addEventListener('focus', () => { input.select(); render(); });
    input.addEventListener('input', render);
    input.addEventListener('keydown', (e) => {
      if (e.key === 'ArrowDown') { e.preventDefault(); if (list.hidden) render(); highlight(active + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(active - 1); }
      else if (e.key === 'Enter' && !list.hidden) {
        e.preventDefault();
        const li = list.querySelectorAll('li[data-value]')[active];
        if (li) choose(li.dataset.value);
      } else if (e.key === 'Escape') { list.hidden = true; showSelected(); }
    });
    list.addEventListener('mousedown', (e) => {
      const li = e.target.closest('li[data-value]');
      if (li) { e.preventDefault(); choose(li.dataset.value); }
    });
    input.addEventListener('blur', () => { list.hidden = true; showSelected(); });
  });

  // ---------- Clickable table rows ----------
  document.querySelectorAll('tr[data-href]').forEach((tr) => {
    tr.addEventListener('click', (e) => { if (!e.target.closest('a,button,form')) location.href = tr.dataset.href; });
  });

  // ---------- Confirm popup ----------
  const modal = document.createElement('div');
  modal.className = 'modal';
  modal.hidden = true;
  modal.innerHTML = '<div class="modal-box" role="dialog" aria-modal="true">'
    + '<div class="modal-icon"><i class="bi bi-question-circle"></i></div>'
    + '<p class="modal-msg"></p><p class="modal-extra"></p>'
    + '<div class="modal-actions"><button type="button" class="btn btn-light" data-no>Cancel</button>'
    + '<button type="button" class="btn" data-yes>Confirm</button></div></div>';
  document.body.appendChild(modal);
  const ask = (msg, extra = '') => new Promise((resolve) => {
    modal.querySelector('.modal-msg').textContent = msg;
    const ex = modal.querySelector('.modal-extra');
    ex.textContent = extra;
    ex.hidden = !extra;
    modal.hidden = false;
    modal.querySelector('[data-yes]').focus();
    const done = (v) => {
      modal.hidden = true;
      modal.onclick = null;
      document.removeEventListener('keydown', onKey);
      resolve(v);
    };
    const onKey = (e) => { if (e.key === 'Escape') done(false); };
    document.addEventListener('keydown', onKey);
    modal.onclick = (e) => {
      if (e.target.closest('[data-yes]')) done(true);
      else if (e.target.closest('[data-no]') || e.target === modal) done(false);
    };
  });

  // Links / buttons: data-confirm="message"
  document.addEventListener('click', async (e) => {
    const el = e.target.closest('[data-confirm]');
    if (!el || el.dataset.confirmed) return;
    e.preventDefault();
    if (!(await ask(el.dataset.confirm))) return;
    el.dataset.confirmed = '1';
    el.click();
    delete el.dataset.confirmed;
  });

  // Forms: data-confirm-submit="Pay {amount:money} by {method}?"
  //        optional data-confirm-extra + data-confirm-extra-when="field:value"
  const fieldVal = (form, name) => {
    const f = form.elements[name];
    return f ? String(f.value ?? '') : '';
  };
  const fmt = (v, how) => {
    if (how === 'money') return money(parseFloat(v) || 0);
    if (how === 'cap') return v.charAt(0).toUpperCase() + v.slice(1);
    return v;
  };
  document.addEventListener('submit', async (e) => {
    const form = e.target;
    const tpl = form.dataset.confirmSubmit;
    if (!tpl || form.dataset.confirmed) return;
    e.preventDefault();
    const msg = tpl.replace(/\{(\w+)(?::(\w+))?\}/g, (_, k, how) => fmt(fieldVal(form, k), how));
    let extra = '';
    if (form.dataset.confirmExtra && form.dataset.confirmExtraWhen) {
      const [k, want] = form.dataset.confirmExtraWhen.split(':');
      const got = fieldVal(form, k);
      const same = !isNaN(parseFloat(want)) && !isNaN(parseFloat(got))
        ? round2(parseFloat(got)) >= round2(parseFloat(want))
        : got === want;
      if (same) extra = form.dataset.confirmExtra;
    }
    if (!(await ask(msg, extra))) return;
    form.dataset.confirmed = '1';
    form.requestSubmit(e.submitter || undefined);
  });

  // Status card: Save button only enabled when a different status is picked
  document.querySelectorAll('[data-status-form]').forEach((form) => {
    const btn = form.querySelector('button[type=submit]');
    if (!btn) return;
    const initial = fieldVal(form, 'status');
    form.addEventListener('change', () => { btn.disabled = fieldVal(form, 'status') === initial; });
  });

  // ---------- Show chosen file name ----------
  document.querySelectorAll('input[type=file][data-file-label]').forEach((input) => {
    input.addEventListener('change', () => {
      const out = input.closest('label')?.querySelector('[data-file-name]');
      if (out) out.textContent = input.files[0] ? input.files[0].name : 'Choose file';
    });
  });

  // ---------- Image preview ----------
  document.querySelectorAll('input[type=file][data-preview]').forEach((input) => {
    input.addEventListener('change', () => {
      const f = input.files[0];
      const img = document.getElementById(input.dataset.preview);
      if (f && img) { img.src = URL.createObjectURL(f); img.hidden = false; }
    });
  });

  // ---------- Password toggle ----------
  document.querySelectorAll('[data-toggle-pw]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const input = btn.parentElement.querySelector('input');
      input.type = input.type === 'password' ? 'text' : 'password';
      btn.querySelector('i').className = input.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
    });
  });

  // ---------- Prevent double submit ----------
  document.addEventListener('submit', (e) => {
    const btn = e.submitter;
    if (btn && btn.classList.contains('btn') && !e.defaultPrevented) setTimeout(() => (btn.disabled = true), 0);
  });

  // ---------- Toast auto-hide ----------
  document.querySelectorAll('.toast').forEach((t, i) => {
    setTimeout(() => { t.classList.add('hide'); setTimeout(() => t.remove(), 300); }, 3500 + i * 300);
    t.addEventListener('click', () => t.remove());
  });
})();
