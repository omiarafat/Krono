/* Team Board: Actions menu + drag-and-drop. The page only ASKS; the server decides (403/409/422/423) and its reason is shown. */
(function () {
  var root = document.querySelector('[data-board]'); if (!root) return;
  var url = root.dataset.moveUrl, token = (document.querySelector('input[name=_csrf]') || {}).value || '';
  var modal = document.getElementById('board-modal'), mform = modal.querySelector('form'), pending = null, busy = false;
  var TEXT = {
    feedback: ['Request changes', 'This moves the task to Changes Requested and notifies the primary assignee and collaborators. Feedback text is required.', 'What should change?', 'Describe what is missing or wrong…', 'Send feedback', 'Enter feedback or attach a file.'],
    reason: ['Reopen task', 'The task goes back to In Progress. Write why it is being reopened.', 'Reason for reopening', 'For example: the client found one more issue…', 'Reopen task', 'A reason is required.']
  };
  var STATUS = { todo: 'To Do', in_progress: 'In Progress', in_review: 'In Review', changes_requested: 'Changes Requested', completed: 'Completed' };

  function toast(msg, kind) {
    var box = document.getElementById('board-toasts');
    if (!box) { box = document.createElement('div'); box.id = 'board-toasts'; box.className = 'pointer-events-none fixed right-5 bottom-5 z-50 flex w-full max-w-sm flex-col gap-3 max-sm:right-4 max-sm:left-4 max-sm:max-w-none'; box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
    var ok = kind === 'ok', warn = kind === 'warn', el = document.createElement('div');
    el.className = 'toast'; el.setAttribute('role', ok || warn ? 'status' : 'alert');
    var p = document.createElement('p'); p.className = 'm-0 min-w-0 flex-1 text-tiny leading-copy'; p.textContent = msg;
    var x = document.createElement('button'); x.type = 'button'; x.className = 'cursor-pointer border-0 bg-transparent p-0 text-muted hover:text-ink'; x.textContent = '×'; x.setAttribute('aria-label', 'Dismiss');
    var kill = function () { el.remove(); }; x.addEventListener('click', kill); el.appendChild(p); el.appendChild(x); box.appendChild(el);
    if (ok || warn) setTimeout(kill, ok ? 5000 : 8000);
  }

  function refresh() {
    return fetch(location.href, { headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (html) {
      var doc = new DOMParser().parseFromString(html, 'text/html');
      ['board-results', 'board-chips'].forEach(function (id) { var n = doc.getElementById(id), o = document.getElementById(id); if (n && o) o.replaceWith(n); });
    });
  }

  function send(id, data) {
    if (busy) return Promise.resolve(); busy = true;
    var body = new URLSearchParams(Object.assign({ _csrf: token, id: id }, data));
    return fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, msg: 'Something went wrong. Please try again.' }; }).then(function (j) { j.status = r.status; return j; }); })
      .then(function (j) {
        if (j.ok) { toast(j.msg, 'ok'); if (j.warn) toast(j.warn, 'warn'); } else toast(j.msg || 'Not allowed.', 'err');
        return refresh();
      }).catch(function () { toast('Connection problem. Please try again.', 'err'); })
      .then(function () { busy = false; });
  }

  function ask(card, action, needs, label) {
    if (!needs) return send(card.dataset.task, { action: action });
    var t = TEXT[needs]; pending = { id: card.dataset.task, action: action };
    modal.querySelector('[data-m-title]').textContent = t[0]; modal.querySelector('[data-m-sub]').textContent = t[1]; modal.querySelector('[data-m-label]').textContent = t[2];
    mform.elements.message.placeholder = t[3]; modal.querySelector('[data-m-submit]').textContent = t[4]; modal.querySelector('[data-m-error]').hidden = true; modal.querySelector('[data-m-error]').textContent = t[5];
    mform.elements.message.value = ''; mform.elements.message.removeAttribute('aria-invalid'); modal.showModal(); mform.elements.message.focus();
  }
  modal.querySelectorAll('[data-board-cancel]').forEach(function (b) { b.addEventListener('click', function () { pending = null; modal.close(); }); });
  modal.addEventListener('mousedown', function (e) { if (e.target === modal) { pending = null; modal.close(); } });
  mform.addEventListener('submit', function (e) {
    e.preventDefault(); var v = mform.elements.message.value.trim(), err = modal.querySelector('[data-m-error]');
    if (!v) { err.hidden = false; mform.elements.message.setAttribute('aria-invalid', 'true'); mform.elements.message.focus(); return; }
    var p = pending; pending = null; modal.close(); if (p) send(p.id, { action: p.action, message: v });
  });

  /* Actions menu */
  function closeMenus(except) { document.querySelectorAll('.board-menu:not([hidden])').forEach(function (m) { if (m !== except) { m.hidden = true; var b = m.parentNode.querySelector('[data-board-menu]'); b && b.setAttribute('aria-expanded', 'false'); } }); }
  document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-board-menu]');
    if (btn) { var m = btn.parentNode.querySelector('.board-menu'), open = m.hidden; closeMenus(m); m.hidden = !open; btn.setAttribute('aria-expanded', String(open)); if (open) { var f = m.querySelector('button'); f && f.focus(); } return; }
    var it = e.target.closest('.board-menu-item');
    if (it) { var card = it.closest('.board-card'); closeMenus(); ask(card, it.dataset.act, it.dataset.needs, it.textContent); return; }
    closeMenus();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { var open = document.querySelector('.board-menu:not([hidden])'); if (open) { var b = open.parentNode.querySelector('[data-board-menu]'); closeMenus(); b && b.focus(); } } });

  /* Drag and drop: the card says which targets exist for this person; the server still checks every move */
  var dragging = null;
  document.addEventListener('dragstart', function (e) { var c = e.target.closest && e.target.closest('.board-card[draggable="true"]'); if (!c) return; dragging = c; c.classList.add('is-dragging'); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', c.dataset.task); closeMenus(); });
  document.addEventListener('dragend', function () { if (dragging) dragging.classList.remove('is-dragging'); dragging = null; document.querySelectorAll('.board-col.is-over').forEach(function (c) { c.classList.remove('is-over'); }); });
  document.addEventListener('dragover', function (e) { var col = e.target.closest && e.target.closest('.board-col'); if (!col || !dragging) return; e.preventDefault(); e.dataTransfer.dropEffect = 'move'; col.classList.add('is-over'); });
  document.addEventListener('dragleave', function (e) { var col = e.target.closest && e.target.closest('.board-col'); if (col && !col.contains(e.relatedTarget)) col.classList.remove('is-over'); });
  document.addEventListener('drop', function (e) {
    var col = e.target.closest && e.target.closest('.board-col'); if (!col || !dragging) return; e.preventDefault(); col.classList.remove('is-over');
    var card = dragging, to = col.dataset.col, from = card.dataset.status; dragging = null; card.classList.remove('is-dragging');
    if ((from === 'on_hold' ? 'todo' : from) === to) return;
    var moves = {}; try { moves = JSON.parse(card.dataset.moves || '{}'); } catch (x) {}
    if (!moves[to]) { toast('Not allowed: ' + (STATUS[from === 'on_hold' ? 'todo' : from] || from) + ' → ' + (STATUS[to] || to) + ' is not a workflow step for you. Use the task actions.', 'err'); return; }
    ask(card, moves[to][0], moves[to][1]);
  });
})();
