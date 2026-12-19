/*!
 * Handoff chat widget.
 *   <script src="https://YOUR-APP/widget.js" data-key="wk_..." defer></script>
 * Lives in a Shadow DOM, so the host website's CSS cannot break it and it cannot break the site.
 * All message text is inserted with textContent: no HTML injection is possible.
 */
(function () {
  var script = document.currentScript;
  if (!script || document.getElementById('handoff-widget')) return;

  var key = script.getAttribute('data-key');
  if (!key) { console.error('[handoff] missing data-key on the script tag'); return; }

  var api = new URL(script.src).origin + '/api/widget';
  var storeKey = 'handoff_conversation_' + key;
  var GREETING = 'Hi! Ask me anything about our products, shipping or policies.';
  var state = { open: false, conversation: null, status: 'ai', busy: false, shown: {}, handoff: false, loaded: false, timer: null };
  try { state.conversation = localStorage.getItem(storeKey); } catch (e) {}

  /* ------------------------------------------------------------ styles */
  var css = '\
:host{all:initial}\
*{box-sizing:border-box}\
.w{font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;font-size:14px;line-height:1.45;color:#13201D}\
button{font:inherit;cursor:pointer}\
.launch{position:fixed;right:20px;bottom:20px;width:58px;height:58px;border-radius:50%;border:0;background:#0E5A4A;color:#fff;display:grid;place-items:center;box-shadow:0 6px 22px rgba(10,40,34,.32);transition:transform .15s,background .15s;z-index:2147483000}\
.launch:hover{background:#0A4538;transform:scale(1.05)}\
.launch:focus-visible,.x:focus-visible,.send:focus-visible{outline:3px solid #E8A317;outline-offset:2px}\
.launch .dotn{position:absolute;top:3px;right:3px;width:14px;height:14px;border-radius:50%;background:#E8A317;border:2px solid #fff;display:none}\
.launch.unread .dotn{display:block}\
.panel{position:fixed;right:20px;bottom:90px;width:384px;max-width:calc(100vw - 24px);height:min(620px,calc(100vh - 112px));background:#fff;border-radius:16px;box-shadow:0 18px 60px rgba(10,40,34,.28),0 0 0 1px rgba(10,40,34,.06);display:none;flex-direction:column;overflow:hidden;z-index:2147483000}\
.panel.open{display:flex;animation:in .18s ease-out}\
@keyframes in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}\
.head{background:#0E5A4A;color:#fff;padding:14px 16px;display:flex;align-items:center;gap:12px}\
.av{width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.16);display:grid;place-items:center;flex:none}\
.title{font-weight:700;font-size:15px}\
.sub{font-size:12px;opacity:.85;display:flex;align-items:center;gap:6px;margin-top:1px}\
.sub i{width:7px;height:7px;border-radius:50%;background:#7EE0BF;display:inline-block}\
.panel.human .sub i{background:#FFC857}\
.x{margin-left:auto;background:none;border:0;color:#fff;width:32px;height:32px;border-radius:8px;display:grid;place-items:center;opacity:.85}\
.x:hover{background:rgba(255,255,255,.14);opacity:1}\
.log{flex:1;overflow-y:auto;padding:16px;background:#F4F6F2;display:flex;flex-direction:column;gap:12px}\
.row{display:flex;flex-direction:column;max-width:84%;gap:4px}\
.row.customer{align-self:flex-end;align-items:flex-end}\
.lab{font-size:11.5px;font-weight:700;color:#73847D}\
.row.agent .lab{color:#8A5A00}\
.b{padding:9px 13px;border-radius:14px;white-space:pre-wrap;overflow-wrap:anywhere}\
.customer .b{background:#0E5A4A;color:#fff;border-bottom-right-radius:4px}\
.assistant .b{background:#fff;border:1px solid #DCE3DD;border-bottom-left-radius:4px}\
.agent .b{background:#FFF0CC;border-bottom-left-radius:4px}\
.src{font-size:11.5px;color:#44554F;display:flex;flex-wrap:wrap;gap:4px}\
.src span{background:#DDEEE8;color:#0A4538;border-radius:6px;padding:1px 7px}\
.handoff{display:flex;align-items:center;gap:10px;color:#8A5A00;font-size:12.5px;font-weight:600;margin:4px 0}\
.handoff:before,.handoff:after{content:"";flex:1;height:2px;background:#E8A317;opacity:.55;border-radius:2px}\
.note{align-self:center;font-size:12.5px;color:#B3382C;background:#FBE4E1;border-radius:8px;padding:6px 10px}\
.typing{display:flex;gap:4px;padding:12px 14px;background:#fff;border:1px solid #DCE3DD;border-radius:14px;border-bottom-left-radius:4px;align-self:flex-start}\
.typing i{width:6px;height:6px;border-radius:50%;background:#73847D;animation:b 1s infinite}\
.typing i:nth-child(2){animation-delay:.15s}.typing i:nth-child(3){animation-delay:.3s}\
@keyframes b{0%,60%,100%{opacity:.3;transform:none}30%{opacity:1;transform:translateY(-3px)}}\
.form{display:flex;gap:8px;padding:12px;border-top:1px solid #DCE3DD;background:#fff;align-items:flex-end}\
.in{flex:1;border:1px solid #C5CFC8;border-radius:12px;padding:9px 12px;font:inherit;resize:none;max-height:110px;min-height:40px;line-height:1.4;color:#13201D;background:#fff}\
.in:focus{outline:none;border-color:#0E5A4A;box-shadow:0 0 0 3px rgba(14,90,74,.22)}\
.send{width:40px;height:40px;border-radius:12px;border:0;background:#0E5A4A;color:#fff;display:grid;place-items:center;flex:none}\
.send:hover{background:#0A4538}.send[disabled]{opacity:.4;cursor:default}\
@media(max-width:480px){.panel{right:12px;bottom:84px;height:calc(100vh - 100px)}.launch{right:14px;bottom:14px}}\
@media(prefers-reduced-motion:reduce){*{animation:none!important;transition:none!important}}';

  /* ------------------------------------------------------------ DOM */
  var host = document.createElement('div');
  host.id = 'handoff-widget';
  var root = host.attachShadow({ mode: 'open' });

  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text) n.textContent = text;
    return n;
  }
  function svg(path, size) {
    var s = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('width', size || 22); s.setAttribute('height', size || 22);
    s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor'); s.setAttribute('stroke-width', '2');
    s.setAttribute('stroke-linecap', 'round'); s.setAttribute('stroke-linejoin', 'round'); s.setAttribute('aria-hidden', 'true');
    s.innerHTML = path;   // constant strings only
    return s;
  }
  var ICON_CHAT = '<path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.6A8 8 0 1121 12z"/>';
  var ICON_X = '<path d="M6 6l12 12M18 6L6 18"/>';
  var ICON_SEND = '<path d="M5 12h14M13 6l6 6-6 6"/>';

  var wrap = el('div', 'w');
  var style = document.createElement('style'); style.textContent = css;

  var launch = el('button', 'launch'); launch.type = 'button'; launch.setAttribute('aria-label', 'Open chat'); launch.setAttribute('aria-expanded', 'false');
  launch.appendChild(svg(ICON_CHAT, 26)); launch.appendChild(el('span', 'dotn'));

  var panel = el('div', 'panel'); panel.setAttribute('role', 'dialog'); panel.setAttribute('aria-label', 'Chat with support');
  var head = el('div', 'head');
  var av = el('div', 'av'); av.appendChild(svg(ICON_CHAT, 18));
  var htxt = el('div'); htxt.appendChild(el('div', 'title', 'Support'));
  var sub = el('div', 'sub'); sub.appendChild(el('i')); var subText = el('span', null, 'Answers from our help docs'); sub.appendChild(subText); htxt.appendChild(sub);
  var closeBtn = el('button', 'x'); closeBtn.type = 'button'; closeBtn.setAttribute('aria-label', 'Close chat'); closeBtn.appendChild(svg(ICON_X, 18));
  head.appendChild(av); head.appendChild(htxt); head.appendChild(closeBtn);

  var log = el('div', 'log'); log.setAttribute('role', 'log'); log.setAttribute('aria-live', 'polite');
  var form = el('form', 'form');
  var input = el('textarea', 'in'); input.rows = 1; input.maxLength = 1000; input.placeholder = 'Type your question'; input.setAttribute('aria-label', 'Your message');
  var send = el('button', 'send'); send.type = 'submit'; send.setAttribute('aria-label', 'Send message'); send.disabled = true; send.appendChild(svg(ICON_SEND, 18));
  form.appendChild(input); form.appendChild(send);

  panel.appendChild(head); panel.appendChild(log); panel.appendChild(form);
  wrap.appendChild(launch); wrap.appendChild(panel);
  root.appendChild(style); root.appendChild(wrap);
  document.body.appendChild(host);

  /* ------------------------------------------------------------ rendering */
  function scroll() { log.scrollTop = log.scrollHeight; }

  function addMessage(m) {
    if (m.id) { if (state.shown[m.id]) return; state.shown[m.id] = true; }
    var kind = m.role === 'customer' ? 'customer' : m.role === 'agent' ? 'agent' : 'assistant';
    var row = el('div', 'row ' + kind);
    if (kind === 'agent') row.appendChild(el('div', 'lab', 'Support team'));
    row.appendChild(el('div', 'b', m.content));
    if (m.sources && m.sources.length) {
      var s = el('div', 'src');
      m.sources.forEach(function (x) { s.appendChild(el('span', null, 'From ' + x.title)); });
      row.appendChild(s);
    }
    log.appendChild(row);
    scroll();
    if (kind === 'agent' && !state.open) launch.classList.add('unread');
  }

  function addHandoff() {
    if (state.handoff) return;
    state.handoff = true;
    log.appendChild(el('div', 'handoff', 'Handed to our team'));
    scroll();
  }

  function setStatus(status) {
    state.status = status;
    var human = status === 'escalated';
    panel.classList.toggle('human', human);
    subText.textContent = human ? 'Our team will reply here' : 'Answers from our help docs';
  }

  function typing(on) {
    var t = log.querySelector('.typing');
    if (on && !t) { var d = el('div', 'typing'); d.appendChild(el('i')); d.appendChild(el('i')); d.appendChild(el('i')); log.appendChild(d); scroll(); }
    if (!on && t) t.remove();
  }

  function notice(text) { log.appendChild(el('div', 'note', text)); scroll(); }

  /* ------------------------------------------------------------ network */
  function request(path, options) {
    options = options || {};
    options.headers = Object.assign({ 'X-Widget-Key': key, 'Accept': 'application/json', 'Content-Type': 'application/json' }, options.headers);
    return fetch(api + path, options).then(function (r) {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    });
  }
  function remember(token) {
    state.conversation = token;
    try { localStorage.setItem(storeKey, token); } catch (e) {}
  }

  function sendMessage(text) {
    state.busy = true; refreshSend();
    log.querySelectorAll('.note').forEach(function (n) { n.remove(); });
    addMessage({ role: 'customer', content: text });
    typing(true);

    request('/chat', { method: 'POST', body: JSON.stringify({ message: text, conversation: state.conversation || undefined }) })
      .then(function (data) {
        remember(data.conversation);
        typing(false);
        data.messages.forEach(function (m) {
          if (m.role === 'customer') { if (m.id) state.shown[m.id] = true; return; }
          addMessage(m);
        });
        setStatus(data.status);
        if (data.status === 'escalated') addHandoff();
      })
      .catch(function () {
        typing(false);
        notice('That did not send. Check your connection and try again.');
      })
      .then(function () { state.busy = false; refreshSend(); input.focus(); });
  }

  function poll() {
    if (!state.conversation) return;
    var after = 0;
    Object.keys(state.shown).forEach(function (k) { if (+k > after) after = +k; });
    request('/messages?conversation=' + encodeURIComponent(state.conversation) + '&after=' + after)
      .then(function (data) {
        setStatus(data.status);
        data.messages.forEach(addMessage);
      }).catch(function () {});
  }

  function loadHistory() {
    if (!state.conversation) { addMessage({ role: 'assistant', content: GREETING }); return; }
    request('/messages?conversation=' + encodeURIComponent(state.conversation) + '&after=0')
      .then(function (data) {
        var lastAi = -1;
        data.messages.forEach(function (m, i) { if (m.role === 'assistant') lastAi = i; });
        data.messages.forEach(function (m, i) {
          addMessage(m);
          if (i === lastAi && data.status === 'escalated') addHandoff();
        });
        setStatus(data.status);
      })
      .catch(function () {
        state.conversation = null;
        try { localStorage.removeItem(storeKey); } catch (e) {}
        addMessage({ role: 'assistant', content: GREETING });
      });
  }

  /* ------------------------------------------------------------ behaviour */
  function refreshSend() { send.disabled = state.busy || !input.value.trim(); }

  function toggle(open) {
    state.open = open;
    panel.classList.toggle('open', open);
    launch.setAttribute('aria-expanded', String(open));
    launch.setAttribute('aria-label', open ? 'Close chat' : 'Open chat');
    if (open) {
      launch.classList.remove('unread');
      if (!state.loaded) { state.loaded = true; loadHistory(); }
      setTimeout(function () { input.focus(); scroll(); }, 30);
    } else {
      launch.focus();
    }
  }

  launch.addEventListener('click', function () { toggle(!state.open); });
  closeBtn.addEventListener('click', function () { toggle(false); });
  panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') toggle(false); });

  input.addEventListener('input', function () {
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight, 110) + 'px';
    refreshSend();
  });
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); form.requestSubmit(); }
  });
  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var text = input.value.trim();
    if (!text || state.busy) return;
    input.value = ''; input.style.height = 'auto';
    sendMessage(text);
  });

  // Check for replies: quickly while the chat is open, slowly (to light the unread dot) when a person is involved.
  setInterval(function () {
    if (state.open) poll();
  }, 4000);
  setInterval(function () {
    if (!state.open && state.conversation && state.status === 'escalated') poll();
  }, 10000);

  // A returning visitor with an open human conversation should see the unread dot without opening the chat.
  if (state.conversation) {
    request('/messages?conversation=' + encodeURIComponent(state.conversation) + '&after=0').then(function (d) { setStatus(d.status); }).catch(function () {});
  }
})();
