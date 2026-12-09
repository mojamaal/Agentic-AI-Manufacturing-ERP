/* Copilot UI: the docked panel and the full chat page share this controller. */
(function () {
  const root = document.querySelector('[data-ai-surface]');
  if (!root) return;
  const isDock = root.dataset.aiSurface === 'dock';
  const $ = (s, el) => (el || root).querySelector(s);
  const thread = $('[data-ai-thread]'), scroll = $('[data-ai-scroll]'), welcome = $('[data-ai-welcome]');
  const form = $('[data-ai-form]'), input = $('[data-ai-input]'), fileInput = $('[data-ai-file]'), chip = $('[data-ai-filechip]');
  const panel = $('[data-ai-panel]');
  const API = window.APP.url + '/api/ai.php', CHAT = window.APP.url + '/api/ai_chat.php';
  const icons = () => window.CalitradeUI && window.CalitradeUI.refreshIcons();
  const store = { get: k => { try { return localStorage.getItem(k); } catch (e) { return null; } }, set: (k, v) => { try { localStorage.setItem(k, v); } catch (e) {} } };
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const chatKey = 'ai.conversation.' + (window.APP.uid || '');
  let conversation = 0, busy = false, mode = store.get('ai.mode') || 'ask';

  /* ---- markdown (input is escaped before any tag is added) ---- */
  function inline(s) {
    return s.replace(/`([^`]+)`/g, '<code>$1</code>')
      .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
      .replace(/(^|[\s(])_([^_]+)_(?=[\s).,:;!?]|$)/g, '$1<em>$2</em>')
      .replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (m, t, u) => /^(\/(?!\/)|https?:\/\/|mailto:)/.test(u) ? `<a href="${u}"${u[0] === '/' ? '' : ' target="_blank" rel="noopener noreferrer"'}>${t}</a>` : t);
  }
  function markdown(src) {
    const lines = esc(src).split(/\r?\n/);
    let out = '', i = 0;
    const cells = l => l.replace(/^\s*\||\|\s*$/g, '').split('|').map(c => inline(c.trim()));
    while (i < lines.length) {
      const l = lines[i];
      if (/^```/.test(l)) {
        const buf = []; i++;
        while (i < lines.length && !/^```/.test(lines[i])) buf.push(lines[i++]);
        i++; out += `<pre><code>${buf.join('\n')}</code></pre>`;
      } else if (/^\s*\|/.test(l) && /^\s*\|?[\s:|-]+$/.test(lines[i + 1] || '')) {
        const head = cells(l); i += 2;
        let body = '';
        while (i < lines.length && /^\s*\|/.test(lines[i])) body += '<tr>' + cells(lines[i++]).map(c => `<td>${c}</td>`).join('') + '</tr>';
        out += `<div class="ai-table"><table><thead><tr>${head.map(c => `<th>${c}</th>`).join('')}</tr></thead><tbody>${body}</tbody></table></div>`;
      } else if (/^\s*([-*]|\d+\.)\s+/.test(l)) {
        const tag = /^\s*\d/.test(l) ? 'ol' : 'ul';
        let items = '';
        while (i < lines.length && /^\s*([-*]|\d+\.)\s+/.test(lines[i])) items += `<li>${inline(lines[i++].replace(/^\s*([-*]|\d+\.)\s+/, ''))}</li>`;
        out += `<${tag}>${items}</${tag}>`;
      } else if (/^#{1,4}\s/.test(l)) {
        out += `<h4>${inline(l.replace(/^#+\s/, ''))}</h4>`; i++;
      } else if (!l.trim()) { i++; }
      else {
        const buf = [l]; i++;
        while (i < lines.length && lines[i].trim() && !/^\s*(\||[-*]\s|\d+\.\s|#{1,4}\s|```)/.test(lines[i])) buf.push(lines[i++]);
        out += `<p>${inline(buf.join('<br>'))}</p>`;
      }
    }
    return out;
  }

  /* ---- rendering ---- */
  const bottom = () => { scroll.scrollTop = scroll.scrollHeight; };
  function openPanel(open) {
    if (!panel) return;
    panel.hidden = !open;
    root.classList.toggle('is-open', open);
    store.set('ai.dock.open', open ? '1' : '0');
    if (open) { bottom(); status(); }
  }
  function showWelcome(show) { if (welcome) welcome.hidden = !show; root.classList.toggle('has-thread', !show); }

  function userBubble(text, file) {
    const el = document.createElement('div');
    el.className = 'ai-msg user';
    el.innerHTML = `<div class="ai-bubble">${file ? `<span class="ai-attached"><i data-lucide="paperclip"></i>${esc(file)}</span>` : ''}${esc(text)}</div>`;
    thread.appendChild(el);
    return el;
  }
  function assistantBlock() {
    const el = document.createElement('div');
    el.className = 'ai-msg assistant';
    el.innerHTML = '<span class="ai-avatar"><i data-lucide="sparkles"></i></span><div class="ai-body"><div class="ai-tools"></div><div class="ai-text"></div><div class="ai-cards"></div><div class="ai-foot" hidden><button type="button" data-copy title="Copy"><i data-lucide="copy"></i></button><button type="button" data-print title="Print or save as PDF"><i data-lucide="printer"></i></button><button type="button" data-csv title="Download tables as CSV"><i data-lucide="download"></i></button></div></div>';
    thread.appendChild(el);
    return el;
  }
  function setText(el, raw) { el.dataset.raw = raw; $('.ai-text', el).innerHTML = markdown(raw); }
  function addTool(el, t) {
    const s = document.createElement('span');
    s.className = 'ai-tool';
    s.innerHTML = `<i data-lucide="${esc(t.icon)}"></i><b>${esc(t.agent)}</b>${esc(t.label)}`;
    $('.ai-tools', el).appendChild(s);
  }
  function card(a) {
    const el = document.createElement('div');
    el.className = 'ai-card ' + a.status;
    const state = { pending: 'Waiting for approval', executed: 'Done', rejected: 'Rejected', failed: 'Failed' }[a.status] || a.status;
    el.innerHTML = `<div class="ai-card-head"><span>${esc(a.label)}</span><em>${esc(state)}</em></div><b>${esc(a.title)}</b><pre>${esc(a.summary)}</pre>`
      + (a.result ? `<p class="ai-card-result">${esc(a.result)}</p>` : '')
      + '<div class="ai-card-actions">'
      + (a.status === 'pending' && a.can_decide ? '<button type="button" class="btn btn-primary btn-sm" data-decide="approve">Approve</button>' : '')
      + (a.status === 'pending' ? '<button type="button" class="btn btn-secondary btn-sm" data-decide="reject">Reject</button>' : '')
      + (a.status === 'pending' && !a.can_decide ? '<small>Needs approval from someone with permission.</small>' : '')
      + (a.url ? `<a class="btn btn-secondary btn-sm" href="${esc(a.url)}">Open</a>` : '') + '</div>';
    el.querySelectorAll('[data-decide]').forEach(b => b.addEventListener('click', async () => {
      el.querySelectorAll('button').forEach(x => x.disabled = true);
      try { const r = await api({ do: b.dataset.decide, id: a.id }, true); el.replaceWith(card(r.action)); icons(); }
      catch (e) { notify(e.message); el.querySelectorAll('button').forEach(x => x.disabled = false); }
    }));
    return el;
  }
  const notify = m => window.CalitradeUI ? window.CalitradeUI.toast(m, 'error') : alert(m);

  async function api(params, post) {
    const body = new URLSearchParams(params);
    if (post) body.set('_token', window.APP.csrf);
    const r = await fetch(post ? API : API + '?' + body, { method: post ? 'POST' : 'GET', body: post ? body : undefined, credentials: 'same-origin', headers: { Accept: 'application/json' } });
    const j = await r.json().catch(() => ({}));
    if (!r.ok) throw new Error(j.error || 'The request failed. Reload the page and try again.');
    return j;
  }

  /* ---- sending ---- */
  async function send(text, spoken) {
    const file = fileInput.files[0] || null;
    text = text.trim();
    if (busy || (!text && !file)) return;
    busy = true; root.classList.add('is-busy');
    openPanel(true); showWelcome(false);
    userBubble(text || 'Read this document', file && file.name);
    const el = assistantBlock();
    el.classList.add('thinking');
    icons(); bottom();
    const fd = new FormData();
    fd.set('_token', window.APP.csrf); fd.set('message', text); fd.set('conversation_id', conversation || ''); fd.set('mode', mode);
    fd.set('agent', root.dataset.agent || 'orchestrator'); fd.set('page', isDock ? document.title + ' (' + location.pathname + location.search + ')' : '');
    if (file) fd.set('file', file);
    if (spoken) fd.set('voice', '1');
    hush();
    input.value = ''; grow(); clearFile();
    let raw = '';
    try {
      const r = await fetch(CHAT, { method: 'POST', body: fd, credentials: 'same-origin' });
      if (!r.ok || !/event-stream/.test(r.headers.get('content-type') || '')) {
        const j = await r.json().catch(() => ({}));
        throw new Error(j.error || 'The copilot is unavailable. Reload the page and try again.');
      }
      const reader = r.body.getReader(), dec = new TextDecoder();
      let buf = '';
      for (;;) {
        const { value, done } = await reader.read();
        if (done) break;
        buf += dec.decode(value, { stream: true });
        let cut;
        while ((cut = buf.indexOf('\n\n')) >= 0) {
          const block = buf.slice(0, cut); buf = buf.slice(cut + 2);
          const ev = (block.match(/^event: (.*)$/m) || [])[1], data = (block.match(/^data: (.*)$/m) || [])[1];
          if (!ev || !data) continue;
          const d = JSON.parse(data), near = scroll.scrollHeight - scroll.scrollTop - scroll.clientHeight < 120;
          if (ev === 'start') setConversation(d.conversation_id, d.title);
          else if (ev === 'tool') addTool(el, d);
          else if (ev === 'delta') { el.classList.remove('thinking'); raw += d.text; setText(el, raw); }
          else if (ev === 'action') $('.ai-cards', el).appendChild(card(d));
          else if (ev === 'error') { el.classList.remove('thinking'); raw += (raw ? '\n\n' : '') + d.message; setText(el, raw); }
          else if (ev === 'done') { finish(el); root.dispatchEvent(new CustomEvent('ai:done')); }
          icons();
          if (near) bottom();
        }
      }
    } catch (e) {
      setText(el, raw + (raw ? '\n\n' : '') + e.message);
    }
    finish(el);
    busy = false; root.classList.remove('is-busy');
    if (spoken && speakBox.checked) speak(el);
  }
  function finish(el) { el.classList.remove('thinking'); $('.ai-foot', el).hidden = false; }

  function setConversation(id, title) {
    conversation = id;
    store.set(chatKey, id);
    const t = $('[data-ai-title]');
    if (t && title) t.textContent = title;
    const x = $('[data-ai-expand]');
    if (x) x.href = window.APP.url + '/ai/chat.php?c=' + id;
    if (!isDock) history.replaceState(null, '', '?c=' + id);
  }
  function reset() {
    conversation = 0; store.set(chatKey, '');
    thread.innerHTML = ''; showWelcome(true);
    const t = $('[data-ai-title]'); if (t) t.textContent = 'New chat';
    const x = $('[data-ai-expand]'); if (x) x.href = window.APP.url + '/ai/chat.php';
    if (!isDock) history.replaceState(null, '', location.pathname);
    input.focus();
  }
  async function load(id) {
    let r;
    try { r = await api({ do: 'get', id }); } catch (e) { reset(); return; }
    thread.innerHTML = '';
    setConversation(r.conversation.id, r.conversation.title);
    r.messages.forEach(m => {
      if (m.role === 'user') return userBubble(m.content, m.file);
      const el = assistantBlock();
      (m.tools || []).forEach(t => addTool(el, t));
      setText(el, m.content);
      m.actions.forEach(a => $('.ai-cards', el).appendChild(card(a)));
      finish(el);
    });
    showWelcome(!r.messages.length);
    icons(); bottom();
  }

  /* ---- message tools ---- */
  thread.addEventListener('click', e => {
    const b = e.target.closest('.ai-foot button');
    if (!b) return;
    const msg = b.closest('.ai-msg');
    if (b.hasAttribute('data-copy')) navigator.clipboard && navigator.clipboard.writeText(msg.dataset.raw || '');
    else if (b.hasAttribute('data-print')) {
      const w = window.open('', '_blank');
      if (!w) return;
      w.document.write(`<title>Copilot report</title><style>body{font:13px/1.55 Segoe UI,sans-serif;margin:32px;color:#111}table{border-collapse:collapse;width:100%;margin:12px 0}td,th{border:1px solid #bbb;padding:5px 8px;text-align:left}</style><h3>Copilot report · ${esc(new Date().toLocaleString())}</h3>${$('.ai-text', msg).innerHTML}`);
      w.document.close(); w.print();
    } else {
      const tables = msg.querySelectorAll('table');
      if (!tables.length) return notify('This answer has no table to download.');
      const csv = [...tables].map(t => [...t.rows].map(r => [...r.cells].map(c => {
        let v = c.textContent;
        if (/^[=+\-@]/.test(v) && isNaN(v.replace(/,/g, ''))) v = "'" + v; // spreadsheet formula guard
        return '"' + v.replace(/"/g, '""') + '"';
      }).join(',')).join('\r\n')).join('\r\n\r\n');
      const a = document.createElement('a');
      a.href = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv' }));
      a.download = 'copilot-report.csv';
      a.click();
      URL.revokeObjectURL(a.href);
    }
  });

  /* ---- composer ---- */
  function grow() { input.style.height = 'auto'; input.style.height = Math.min(input.scrollHeight, 150) + 'px'; }
  function clearFile() { fileInput.value = ''; chip.hidden = true; chip.innerHTML = ''; }
  form.addEventListener('submit', e => { e.preventDefault(); send(input.value); });
  input.addEventListener('input', grow);
  input.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); send(input.value); } });
  input.addEventListener('focus', () => openPanel(true));
  input.addEventListener('click', () => { if (panel && panel.hidden) openPanel(true); });
  $('[data-ai-attach]').addEventListener('click', () => fileInput.click());
  fileInput.addEventListener('change', () => {
    const f = fileInput.files[0];
    if (!f) return clearFile();
    chip.hidden = false;
    chip.innerHTML = `<i data-lucide="file-text"></i><span>${esc(f.name)}</span><button type="button" aria-label="Remove">&times;</button>`;
    chip.querySelector('button').addEventListener('click', clearFile);
    icons(); openPanel(true); input.focus();
  });
  /* ---- voice commands ---- */
  const mic = $('[data-ai-mic]'), Speech = window.SpeechRecognition || window.webkitSpeechRecognition, synth = window.speechSynthesis;
  const bar = $('[data-ai-voice]'), barStatus = $('[data-ai-voice-status]'), langBox = $('[data-ai-voice-lang]'), speakBox = $('[data-ai-voice-speak]');
  const HINT = 'Try “open sales orders”, “new chat”, “approve it”, or just ask a question.';
  const say = msg => { bar.hidden = false; barStatus.textContent = msg; };
  let rec = null, recorder = null, useRecorder = !Speech;
  langBox.value = store.get('ai.voice.lang') || 'en-US';
  speakBox.checked = store.get('ai.voice.speak') !== '0';
  langBox.addEventListener('change', () => { store.set('ai.voice.lang', langBox.value); if (rec) rec.abort(); });
  speakBox.addEventListener('change', () => { store.set('ai.voice.speak', speakBox.checked ? '1' : '0'); if (!speakBox.checked) hush(); });
  $('[data-ai-voice-close]').addEventListener('click', () => { stopListening(true); hush(); bar.hidden = true; });

  function hush() { if (synth) synth.cancel(); }
  function speakText(text) {
    if (!synth || !text) return;
    hush();
    // The reply's own script decides the voice, whatever language was chosen for listening.
    const lang = /[\u0D80-\u0DFF]/.test(text) ? 'si-LK' : /[\u0B80-\u0BFF]/.test(text) ? 'ta-LK' : 'en-US';
    const voices = synth.getVoices();
    const voice = voices.find(v => v.lang.replace('_', '-') === lang) || voices.find(v => v.lang.startsWith(lang.slice(0, 2)));
    if (!voice && lang !== 'en-US' && voices.length) return say('This computer has no voice for that language, so the reply is on screen only.');
    // Sentence by sentence: some browsers cut long utterances off.
    text.split(/(?<=[.!?])\s+|\n+/).map(s => s.trim()).filter(Boolean).slice(0, 12).forEach(s => {
      const u = new SpeechSynthesisUtterance(s);
      u.lang = lang; if (voice) u.voice = voice;
      synth.speak(u);
    });
  }
  function speak(el) {
    const copy = $('.ai-text', el).cloneNode(true);
    const hasTable = !!copy.querySelector('table, pre');
    copy.querySelectorAll('table, pre, a').forEach(x => x.remove());
    let text = [...copy.children].map(x => x.textContent.replace(/([^.!?:])$/, '$1.')).join(' ').replace(/\bRs\./g, 'rupees');
    if (hasTable) text += ' The details are on screen.';
    if (el.querySelector('.ai-card.pending')) text += ' Say approve it, or reject it.';
    speakText(text);
  }
  const reply = msg => { say(msg); speakBox.checked && speakText(msg); };

  const words = s => s.toLowerCase().replace(/&/g, ' and ').replace(/[^a-z0-9 ]+/g, ' ').split(' ').filter(w => w && w !== 'and' && w !== 'the').map(w => w.replace(/s$/, '')).join(' ');
  /* Names people say that differ from the menu labels (singular, as words() returns them). */
  const ALIASES = { 'sale order': 'customer order', 'order': 'customer order', 'home': 'dashboard', 'inventory': 'stock movement', 'mrp': 'material requirement', 'user': 'staff role', 'staff': 'staff role', 'chat': 'ai assistant', 'copilot': 'ai assistant', 'briefing': 'ai briefing', 'approval': 'task approval', 'production order': 'manufacturing order', 'supplier bill': 'supplier invoice', 'stock': 'stock movement' };
  function findPage(name) {
    const want = ALIASES[words(name)] || words(name);
    if (!want) return null;
    const links = [...document.querySelectorAll('.sidebar a.nav-item')].map(a => ({ a, label: a.querySelector('.nav-label').textContent.trim() }));
    return links.find(l => words(l.label) === want) || links.find(l => words(l.label).startsWith(want + ' ')) || links.find(l => (' ' + words(l.label) + ' ').includes(' ' + want + ' '));
  }
  /* Commands handled here; everything else is a question for the copilot. */
  function command(heard) {
    const t = heard.toLowerCase().replace(/[.!?,]+/g, '').replace(/^(hey |ok |okay )?(copilot|calitrade)\s+/, '').replace(/^please\s+|\s+please$/g, '').trim();
    let m;
    if (/^(stop|stop (talking|reading|speaking)|be quiet|quiet)$/.test(t)) { hush(); say('Stopped.'); return true; }
    if (/^(read|repeat) (it|that|the answer|the reply)( again)?$/.test(t)) {
      const last = [...thread.querySelectorAll('.ai-msg.assistant')].pop();
      last ? speak(last) : reply('There is no answer to read yet.');
      return true;
    }
    if (/^(start (a )?)?new (chat|conversation)$/.test(t)) { if (!busy) { openPanel(true); reset(); reply('New chat.'); } return true; }
    if (isDock && /^(close|hide|minimi[sz]e)( the)?( chat| copilot| panel)?$/.test(t)) { openPanel(false); bar.hidden = true; return true; }
    if ((m = t.match(/^(approve|reject)( it| that| this| the proposal)?$/))) {
      openPanel(true);
      const buttons = thread.querySelectorAll(`.ai-card.pending [data-decide="${m[1]}"]:not(:disabled)`);
      if (!buttons.length) reply(`There is nothing here for you to ${m[1]}.`);
      else if (buttons.length > 1) reply(`${buttons.length} proposals are waiting. Tap the one you want to ${m[1]}.`);
      else {
        // A misheard word must never change records, so a click still confirms it.
        const title = buttons[0].closest('.ai-card').querySelector('b').textContent;
        if (confirm(`${m[1] === 'approve' ? 'Approve' : 'Reject'}: ${title}?`)) { buttons[0].click(); reply(m[1] === 'approve' ? 'Approving.' : 'Rejecting.'); }
      }
      return true;
    }
    if ((m = t.match(/^(?:open|go to|goto|navigate to|take me to)\s+(?:the |my )?(.+?)(?: page| screen)?$/))) {
      const page = findPage(m[1]);
      if (page) { reply(`Opening ${page.label}.`); setTimeout(() => { location.href = page.a.href; }, 700); return true; }
    }
    return false;
  }
  function heardAll(text, dictating) {
    text = text.trim();
    if (!text) return say('I did not hear anything. Tap the microphone and try again.');
    if (dictating) return say('Added to your message. Press send when ready.');
    input.value = ''; grow();
    say(`Heard: “${text}”`);
    if (command(text)) return;
    if (busy) { input.value = text; grow(); return say('Still answering the last question. Press send when it finishes.'); }
    send(text, true);
  }
  function listening(on) { mic.classList.toggle('on', on); mic.title = on ? 'Stop listening' : 'Voice command (Alt+V)'; }
  function stopListening(discard) {
    if (rec) { discard ? rec.abort() : rec.stop(); }
    if (recorder) { recorder.discard = discard; recorder.stop(); }
  }
  function listen() {
    if (rec || recorder) return stopListening(false);
    if (!window.isSecureContext) return notify('Voice needs a secure address: use http://localhost on this computer, or https.');
    hush();
    if (useRecorder) return record();
    // Text already typed means dictation; an empty box means a command.
    const before = input.value.trim(), dictating = before !== '';
    let heard = '', failed = false;
    const r = rec = new Speech();
    r.lang = langBox.value; r.interimResults = true;
    r.onresult = e => { heard = [...e.results].map(x => x[0].transcript).join(''); input.value = (dictating ? before + ' ' : '') + heard; grow(); };
    r.onerror = e => {
      failed = true;
      if (['network', 'service-not-allowed', 'language-not-supported'].includes(e.error)) { useRecorder = true; say('Browser speech recognition is unavailable. Tap the microphone again to record instead.'); }
      else if (e.error === 'not-allowed') say('Allow microphone access for this site, then try again.');
      else if (e.error === 'no-speech') say('I did not hear anything. Tap the microphone and try again.');
      else if (e.error !== 'aborted') say('Voice input failed: ' + e.error);
      else { failed = true; input.value = before; grow(); }
    };
    r.onend = () => { rec = null; listening(false); if (!failed) heardAll(heard, dictating); };
    listening(true); say('Listening… ' + HINT);
    r.start();
  }
  async function record() {
    if (!navigator.mediaDevices || !window.MediaRecorder) return notify('Voice input is not supported in this browser.');
    let stream;
    try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); }
    catch (e) { return say('Allow microphone access for this site, then try again.'); }
    const chunks = [], dictating = input.value.trim() !== '';
    const r = recorder = new MediaRecorder(stream);
    const limit = setTimeout(() => r.state === 'recording' && r.stop(), 45000);
    r.ondataavailable = e => chunks.push(e.data);
    r.onstop = async () => {
      clearTimeout(limit); stream.getTracks().forEach(t => t.stop()); recorder = null; listening(false);
      if (r.discard) return;
      say('Transcribing…');
      const fd = new FormData();
      fd.set('do', 'transcribe'); fd.set('_token', window.APP.csrf); fd.set('lang', langBox.value);
      fd.set('audio', new Blob(chunks, { type: r.mimeType }), 'speech');
      try {
        const res = await fetch(API, { method: 'POST', body: fd, credentials: 'same-origin' });
        const j = await res.json().catch(() => ({}));
        if (!res.ok) throw new Error(j.error || 'The recording could not be transcribed.');
        if (dictating) { input.value += ' ' + j.text; grow(); }
        heardAll(j.text, dictating);
      } catch (e) { say(e.message); }
    };
    listening(true); say('Recording… tap the microphone again when you finish.');
    r.start();
  }
  mic.addEventListener('click', listen);
  document.addEventListener('keydown', e => {
    if (e.altKey && !e.ctrlKey && e.code === 'KeyV') { e.preventDefault(); listen(); }
    if (e.key === 'Escape') { stopListening(true); hush(); }
  });
  window.addEventListener('pagehide', hush);
  root.addEventListener('click', e => { const b = e.target.closest('[data-ai-ask]'); if (b) send(b.dataset.aiAsk); });

  /* ---- mode picker ---- */
  const picker = $('[data-ai-mode]');
  function setMode(m) {
    const b = picker.querySelector(`[data-mode="${m}"]`) || picker.querySelector('[data-mode="ask"]');
    mode = b.dataset.mode; store.set('ai.mode', mode);
    picker.querySelectorAll('[data-mode]').forEach(x => x.classList.toggle('on', x === b));
    $('[data-ai-mode-label]', picker).textContent = b.querySelector('b').textContent;
    picker.classList.toggle('auto', mode === 'auto');
  }
  const menu = $('.ai-menu', picker);
  $('.ai-mode-btn', picker).addEventListener('click', e => { e.stopPropagation(); menu.hidden = !menu.hidden; });
  menu.addEventListener('click', e => { const b = e.target.closest('[data-mode]'); if (b) { setMode(b.dataset.mode); menu.hidden = true; } });
  document.addEventListener('click', e => { if (!picker.contains(e.target)) menu.hidden = true; });
  setMode(mode);

  let asked = false;
  async function status() {
    if (asked) return;
    asked = true;
    try {
      const s = await api({ do: 'status' });
      const el = $('[data-ai-memory]');
      if (el) {
        el.className = 'ai-memory ' + s.memory;
        el.querySelector('span').textContent = { up: 'TencentDB memory on', down: 'Built-in memory (gateway off)', off: 'Long-term memory off' }[s.memory];
      }
    } catch (e) {}
  }

  /* ---- surface specific ---- */
  const openCopilot = q => { openPanel(true); input.focus(); if (q) send(q); };
  document.querySelectorAll('[data-ai-open]').forEach(b => b.addEventListener('click', e => { e.preventDefault(); openCopilot(b.dataset.aiOpen); }));

  if (isDock) {
    $('[data-ai-new]').addEventListener('click', reset);
    $('[data-ai-close]').addEventListener('click', () => { openPanel(false); input.blur(); });
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && !panel.hidden) openPanel(false);
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); openCopilot(); }
    });
    const saved = parseInt(store.get(chatKey), 10);
    if (saved) load(saved).then(() => { if (store.get('ai.dock.open') === '1') openPanel(true); });
    else if (store.get('ai.dock.open') === '1') openPanel(true);
    return;
  }

  /* ---- full chat page: history ---- */
  const list = $('[data-ai-history]'), search = $('[data-ai-search]');
  async function history_() {
    const r = await api({ do: 'list', q: search.value });
    const group = c => c.pinned == 1 ? 'Pinned' : c.age <= 0 ? 'Today' : c.age == 1 ? 'Yesterday' : c.age <= 7 ? 'Previous 7 days' : c.age <= 30 ? 'Previous 30 days' : 'Older';
    let last = '';
    list.innerHTML = r.conversations.map(c => {
      const g = group(c), head = g !== last ? `<div class="ai-group">${g}</div>` : '';
      last = g;
      return head + `<button type="button" class="ai-hist ${c.id == conversation ? 'on' : ''}" data-id="${c.id}">${esc(c.title)}</button>`;
    }).join('') || '<p class="ai-empty">No chats yet.</p>';
  }
  list.addEventListener('click', e => {
    const b = e.target.closest('[data-id]');
    if (b && !busy) { load(+b.dataset.id).then(history_); root.classList.remove('side-open'); }
  });
  let timer;
  search.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(history_, 200); });
  $('[data-ai-new]').addEventListener('click', () => { if (!busy) { reset(); history_(); root.classList.remove('side-open'); } });
  $('[data-ai-sidebar]').addEventListener('click', () => root.classList.toggle(window.innerWidth < 900 ? 'side-open' : 'side-closed'));
  root.addEventListener('ai:done', history_);
  const more = $('[data-ai-more]'), moreMenu = $('[data-ai-moremenu]');
  more.addEventListener('click', e => { e.stopPropagation(); if (conversation) moreMenu.hidden = !moreMenu.hidden; });
  document.addEventListener('click', () => { moreMenu.hidden = true; });
  moreMenu.addEventListener('click', async e => {
    const b = e.target.closest('[data-do]');
    if (!b) return;
    try {
      if (b.dataset.do === 'rename') {
        const t = prompt('Name this chat', $('[data-ai-title]').textContent);
        if (!t) return;
        await api({ do: 'rename', id: conversation, title: t }, true);
        $('[data-ai-title]').textContent = t;
      } else if (b.dataset.do === 'pin') await api({ do: 'pin', id: conversation }, true);
      else if (confirm('Delete this chat? This cannot be undone.')) { await api({ do: 'delete', id: conversation }, true); reset(); }
      history_();
    } catch (err) { notify(err.message); }
  });
  $('[data-ai-forget]').addEventListener('click', async () => {
    if (!confirm('Forget what the copilot remembers about you? Your chat list is kept.')) return;
    try {
      const r = await api({ do: 'forget' }, true);
      alert(r.complete ? 'Memory cleared.' : 'Built-in memory cleared. Start the memory gateway and run this again to clear its stored memories too.');
    } catch (err) { notify(err.message); }
  });

  status();
  const params = new URLSearchParams(location.search);
  root.dataset.agent = params.get('agent') || root.dataset.agent || 'orchestrator';
  (params.get('c') ? load(+params.get('c')) : Promise.resolve()).then(history_).then(() => {
    if (params.get('q') && !params.get('c')) send(params.get('q'));
    else input.focus();
  });
})();
