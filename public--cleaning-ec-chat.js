(function () {
  if (window.__ecChat) return; window.__ecChat = 1;
  var ja = location.pathname.indexOf('/cleaning/ja') === 0;
  var T = ja ? {
    open: 'お問い合わせ', title: 'eStreet!', sub: 'ご予約・お見積り・サポート',
    hi: 'こんにちは。eStreet!です。どのようなご用件でしょうか？ご希望のサービスや日程をお知らせください。写真もお送りいただけます。',
    ph: 'メッセージを入力', send: '送信', photo: '写真を送る', close: '閉じる',
    chips: ['料金を知りたい', '予約する', '予約済みの方'],
    chipsSend: ['清掃の料金を知りたいです'], bookUrl: '/cleaning/ja/book-now/', supportUrl: '/hooks/support.php', channels: 'その他のお問い合わせ方法', support: 'サポート', email: 'メール',
    err: '申し訳ございません。ただいまうまく接続できません。無料見積りフォームからご連絡くださいませ。',
    rate: '短時間にメッセージが多くなっております。しばらくしてからお試しください。',
    quote: '無料見積りフォーム', quoteUrl: '/cleaning/ja/quote/', row: 'チャットで相談', rowSub: '料金をその場でご案内。写真もお送りいただけます。', other: 'LINE・WhatsAppでも相談できます',
    sent: '写真を送信しました', sending: '写真を送信中', done: 'ご依頼を承りました。担当者よりご連絡いたします。'
  } : {
    open: 'How can we help?', title: 'eStreet!', sub: 'Bookings · Quotes · Support',
    hi: 'Hi, welcome to eStreet! How can we help? Tell us what you need and your preferred date, or send us photos.',
    ph: 'Type your message', send: 'Send', photo: 'Add photos', close: 'Close',
    chips: ['Get a price', 'Book a service', 'Existing booking'],
    chipsSend: ['I would like a price for a clean'], bookUrl: '/cleaning/en/book-now/', supportUrl: '/hooks/support.php', channels: 'Other ways to reach us', support: 'Support', email: 'Email',
    err: 'Sorry, I cannot connect right now. Please use the free quote form and we will reply in writing.',
    rate: 'That is a lot of messages in a short time. Please try again in a little while.',
    quote: 'Free quote form', quoteUrl: '/cleaning/en/quote/', row: 'Chat with us', rowSub: 'Get a price in a minute. Photos welcome.', other: 'Prefer LINE or WhatsApp?',
    sent: 'Photos sent', sending: 'Sending photos', done: 'Request received. Our team will be in touch.'
  };
  var API = '/cleaning/api/chat.php';
  var sid = '', hist = [], handoff = null, pendingHuman = null;
  try { var oldHandoff=JSON.parse(sessionStorage.getItem('ecHumanHandoff')||'null'); if(oldHandoff&&/^[a-f0-9]{32}$/.test(oldHandoff.id)&&/^[a-f0-9]{64}$/.test(oldHandoff.token))handoff=oldHandoff; } catch(e){}
  try { sid = sessionStorage.getItem('ecChatSid') || ''; hist = JSON.parse(sessionStorage.getItem('ecChatHist') || '[]'); } catch (e) {}
  if (!/^[a-f0-9]{24}$/.test(sid)) { sid = ''; for (var i = 0; i < 24; i++) sid += Math.floor(Math.random() * 16).toString(16); try { sessionStorage.setItem('ecChatSid', sid); } catch (e) {} }
  function save() { try { sessionStorage.setItem('ecChatHist', JSON.stringify(hist.slice(-50))); } catch (e) {} }
  function saveHandoff(){try{if(handoff)sessionStorage.setItem('ecHumanHandoff',JSON.stringify(handoff));else sessionStorage.removeItem('ecHumanHandoff');}catch(e){}}
  function secureId(){var a=new Uint8Array(16);window.crypto.getRandomValues(a);return Array.from(a,function(n){return n.toString(16).padStart(2,'0');}).join('');}
  var HB='/cleaning/api/chat-handoff.php';
  function hbReq(act,extra){return fetch(HB,{method:'POST',headers:{'Content-Type':'application/json'},credentials:'same-origin',cache:'no-store',body:JSON.stringify(Object.assign({act:act,id:handoff.id,token:handoff.token},extra||{}))}).then(function(res){return res.json();});}

  var css = '#ecc-b{position:fixed;right:16px;bottom:16px;z-index:99998;background:#0B1020;color:#fff;border:1px solid #C8A24A;border-radius:28px;padding:12px 18px;font:600 15px/1 system-ui,-apple-system,Segoe UI,sans-serif;cursor:pointer;box-shadow:0 6px 20px rgba(11,16,32,.35);display:flex;gap:8px;align-items:center}' +
    '#ecc-b:hover{background:#141B34}#ecc-b svg{flex:none;width:19px;height:19px;color:#E8C36E}' +
    '#ecc-p{position:fixed;right:16px;bottom:16px;z-index:99999;width:380px;max-width:calc(100vw - 24px);height:560px;max-height:calc(100vh - 32px);background:#FAF7F1;color:#0F172A;border-radius:16px;box-shadow:0 12px 40px rgba(11,16,32,.35);display:none;flex-direction:column;overflow:hidden;font:15px/1.5 system-ui,-apple-system,Segoe UI,sans-serif}' +
    '#ecc-p.on{display:flex}#ecc-h{background:#0B1020;color:#fff;padding:12px 14px;display:flex;align-items:center;justify-content:space-between}' +
    '#ecc-h b{display:block;font-size:15px}#ecc-h span{font-size:12px;color:#F3E3B5}#ecc-x{background:none;border:0;color:#fff;font-size:24px;line-height:1;cursor:pointer;padding:4px 8px}' +
    '#ecc-m{flex:1;overflow-y:auto;padding:14px;display:flex;flex-direction:column;gap:10px}' +
    '.ecc-r{max-width:86%;padding:10px 13px;border-radius:14px;white-space:pre-wrap;word-wrap:break-word}' +
    '.ecc-a{background:#fff;border:1px solid #E8E4DC;align-self:flex-start}.ecc-u{background:#0B1020;color:#fff;align-self:flex-end}' +
    '.ecc-n{align-self:center;font-size:12px;color:#526071}.ecc-r a{color:#2F5BEA}' +
    '#ecc-c{display:flex;gap:6px;flex-wrap:wrap;padding:0 14px 8px}#ecc-c button,#ecc-c a{background:#fff;border:1px solid #C8A24A;border-radius:16px;padding:6px 12px;font-size:13px;cursor:pointer;color:#0F172A;text-decoration:none;line-height:1.45}' +
    '#ecc-f{display:flex;gap:6px;padding:10px;border-top:1px solid #E8E4DC;background:#fff;align-items:flex-end}' +
    '#ecc-t{flex:1;min-width:0;border:1px solid #E8E4DC;border-radius:12px;padding:9px 11px;font:16px/1.4 system-ui,-apple-system,sans-serif;resize:none;max-height:90px;min-height:40px;font-family:inherit}' +
    '#ecc-s{background:#C8A24A;color:#0B1020;border:0;border-radius:12px;padding:0 14px;font-weight:700;cursor:pointer;min-height:40px}#ecc-s:disabled{opacity:.5}' +
    '#ecc-l{display:flex;justify-content:center;align-items:center;gap:9px;padding:5px 10px;border-top:1px solid #E8E4DC;background:#FAF7F1;flex-shrink:0}#ecc-l a{display:flex;align-items:center;justify-content:center;width:40px;height:40px;border-radius:10px;text-decoration:none;transition:background .15s}#ecc-l a:hover{background:#E8E4DC}#ecc-l a:focus-visible{outline:2px solid #C8A24A;outline-offset:2px}#ecc-l svg{width:25px;height:25px;display:block}#ecc-support{display:none;align-items:center;justify-content:center;width:36px;height:36px;color:#F3E3B5;border-radius:8px;text-decoration:none;margin-left:auto;margin-right:6px}#ecc-support svg{width:21px;height:21px}#ecc-support:hover{background:#222B40}' +
    '#ecc-ph{background:#fff;border:1px solid #E8E4DC;border-radius:12px;width:40px;min-height:40px;cursor:pointer;display:flex;align-items:center;justify-content:center;color:#0B1020}' +
    '@media(max-width:600px){#ecc-p{left:0;right:auto;bottom:0;width:100vw;max-width:100vw;height:88vh;height:88dvh;max-height:88vh;max-height:88dvh;border-radius:16px 16px 0 0}}';
  var st = document.createElement('style'); st.textContent = css; document.head.appendChild(st);

  var b = document.createElement('button'); b.id = 'ecc-b'; b.type = 'button'; b.setAttribute('aria-label', T.title);
  b.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/></svg>';
  b.appendChild(document.createTextNode(T.open)); b.setAttribute('aria-label', T.open); b.setAttribute('aria-expanded', 'false'); b.setAttribute('aria-controls', 'ecc-p');
  var p = document.createElement('div'); p.id = 'ecc-p'; p.setAttribute('role', 'dialog'); p.setAttribute('aria-label', T.title);
  p.innerHTML = '<div id="ecc-h"><div><b></b><span></span></div><a id="ecc-support" href="/hooks/support.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 13v-2a9 9 0 0118 0v2M3 13v3a3 3 0 003 3h2v-8H6a3 3 0 00-3 2zm18 0v3a3 3 0 01-3 3h-2v-8h2a3 3 0 013 2zM16 19c0 2-2 2-4 2"/></svg></a><button id="ecc-x" type="button"></button></div><div id="ecc-m" aria-live="polite"></div><div id="ecc-c"></div>' +
    '<form id="ecc-f"><button id="ecc-ph" type="button"><svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 8h3l2-3h6l2 3h3v11H4z"/><circle cx="12" cy="13" r="3.5"/></svg></button><input id="ecc-fi" type="file" accept="image/*" multiple hidden><textarea id="ecc-t" rows="1"></textarea><button id="ecc-s" type="submit"></button></form>';
  document.body.appendChild(p);
  var $ = function (s) { return p.querySelector(s); };
  $('#ecc-h b').textContent = T.title; $('#ecc-h span').textContent = T.sub;
  $('#ecc-support').setAttribute('aria-label',T.support); $('#ecc-support').title=T.support; $('#ecc-x').textContent = '\u00d7'; $('#ecc-x').setAttribute('aria-label', T.close);
  $('#ecc-t').placeholder = T.ph; $('#ecc-t').setAttribute('aria-label', T.ph);
  $('#ecc-s').textContent = T.send; $('#ecc-ph').setAttribute('aria-label', T.photo); $('#ecc-ph').title = T.photo;
  var msgsEl = $('#ecc-m'), chips = $('#ecc-c'), ta = $('#ecc-t'), sendBtn = $('#ecc-s'), busy = false;

  function esc(s) { return s.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }
  function fmt(s) {
    s = esc(s).replace(/\*\*([^*]+)\*\*/g, '<b>$1</b>');
    return s.replace(/(https:\/\/estreet\.jp\/[^\s<)]*)/g, '<a href="$1" target="_blank" rel="noopener">$1</a>');
  }
  function add(cls, txt, html) { var d = document.createElement('div'); d.className = 'ecc-r ' + cls; if (html) d.innerHTML = fmt(txt); else d.textContent = txt; msgsEl.appendChild(d); msgsEl.scrollTop = msgsEl.scrollHeight; return d; }
  function note(t) { var d = document.createElement('div'); d.className = 'ecc-n'; d.textContent = t; msgsEl.appendChild(d); msgsEl.scrollTop = msgsEl.scrollHeight; }
  function render() {
    msgsEl.innerHTML = ''; add('ecc-a', T.hi, 1);
    hist.forEach(function (m) { add(m.role === 'user' ? 'ecc-u' : 'ecc-a', m.role==='human'?(ja?'eStreet担当者：':'eStreet team: ')+m.content:m.content, m.role === 'assistant'); });
    chips.style.display = hist.length ? 'none' : 'flex'; $('#ecc-support').style.display = hist.length ? 'flex' : 'none'; updateHumanState();
  }
  T.chips.forEach(function (c, i) {
    var x = document.createElement(i === 0 ? 'button' : 'a');
    x.textContent = c;
    if (i === 0) { x.type = 'button'; x.onclick = function () { send(T.chipsSend[0]); }; }
    else x.href = i === 1 ? T.bookUrl : T.supportUrl;
    chips.appendChild(x);
  });

  /* One launcher: open the conversation directly, never the old contact menu.
     The original launcher stays intact but is hidden only after this chat is initialized. */
  var legacy = null;
  function openP(o) {
    p.classList.toggle('on', o);
    b.style.display = o ? 'none' : 'flex';
    b.setAttribute('aria-expanded', String(o));
    if (legacy) legacy.style.display = 'none';
    if (o) { if (!busy) render(); pollHuman(); setTimeout(function () { ta.focus(); }, 50); }
    else b.focus();
  }
  b.onclick = function () { openP(true); }; $('#ecc-x').onclick = function () { openP(false); };
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && p.classList.contains('on')) openP(false); });
  window.ecChatOpen = function () { openP(true); };

  // Three actual external contact channels, not duplicate booking/quote/support routes.
  var channelIcons = {
    line: '<svg viewBox="0 0 28 28" aria-hidden="true"><rect x="1" y="1" width="26" height="26" rx="7" fill="#06C755"/><path fill="#fff" d="M23 12.5c0-4-4-7-9-7s-9 3-9 7c0 3.6 3.3 6.6 7.6 7.1.5.1.8.3.7.8l-.2 1.3c-.1.4.2.6.7.3 4-2.2 9.2-5.6 9.2-9.5z"/><text x="14" y="14.9" fill="#06C755" font-family="Arial,sans-serif" font-size="6.2" font-weight="800" text-anchor="middle">LINE</text></svg>',
    whatsapp: '<svg viewBox="0 0 28 28" aria-hidden="true"><rect x="1" y="1" width="26" height="26" rx="7" fill="#25D366"/><path fill="none" stroke="#fff" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" d="M7 21l1-4a7.8 7.8 0 1 1 3 3z"/><path fill="#fff" d="M11 9.7c-.5-.3-1 0-1.3.4-.8 1.2-.3 2.8 1.2 4.4 1.9 2 4 2.7 5.1 1.9.5-.3.8-.9.6-1.3l-1.9-1c-.4-.2-.7.2-1.1.6-.9-.4-1.7-1.2-2.1-2.1.5-.4.9-.7.7-1.1z"/></svg>',
    email: '<svg viewBox="0 0 28 28" aria-hidden="true"><rect x="1" y="1" width="26" height="26" rx="7" fill="#0B1020"/><g stroke="#fff" stroke-width="1.6" fill="none" stroke-linecap="round" stroke-linejoin="round"><rect x="6.5" y="8" width="15" height="12" rx="2"/><path d="M7 9l7 6 7-6"/></g></svg>'
  };
  function addChannel(container, label, url, external, icon) {
    if (!url) return;
    var a = document.createElement('a');
    a.setAttribute('aria-label', label); a.title = label; a.href = url; a.innerHTML = channelIcons[icon];
    if (external) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
    container.appendChild(a);
  }
  var links = document.createElement('div'); links.setAttribute('role','navigation'); links.id = 'ecc-l'; links.setAttribute('aria-label', T.channels); p.appendChild(links);
  function setChannels(lp) {
    links.replaceChildren();
    var ln = lp && lp.querySelector('a.lr.ln'), wa = lp && lp.querySelector('a.lr.wa'), em = lp && lp.querySelector('a.lau-e');
    addChannel(links, 'LINE', ln ? ln.href : 'https://lin.ee/PuOpmne', true, 'line');
    addChannel(links, 'WhatsApp', wa ? wa.href : 'https://wa.me/817065218813', true, 'whatsapp');
    addChannel(links, T.email, em ? em.href : 'mailto:hello@estreet.jp', false, 'email');
  }
  setChannels(null);
  function mergeLauncher() {
    var lau = document.getElementById('lau'), lp = document.getElementById('lau-p');
    if (!lau || !lp) return false;
    legacy = lau; legacy.style.display = 'none'; legacy.setAttribute('aria-hidden', 'true');
    setChannels(lp); return true;
  }
  document.body.appendChild(b);
  if (!mergeLauncher()) {
    var tries = 0, iv = setInterval(function () { if (mergeLauncher() || ++tries > 40) clearInterval(iv); }, 250);
  }


  /* Quote hero shortcut: submit into the same chat instance, never a second conversation. */
  function mountQuoteHero() {
    var isQuote = /^\/cleaning\/(?:en|ja)\/quote(?:\/|\/index\.html)?$/.test(location.pathname);
    var isHome = /^\/cleaning\/(?:en|ja)(?:\/|\/index\.html)?$/.test(location.pathname);
    var publicPage = /^\/cleaning\/(?:en|ja)\/(?:services|locations|business|solutions|blog|pricing|faq|contact|why-choose-us|glossary|sitemap|partners|support)(?:\/|$)/.test(location.pathname);
    if (!isQuote && !isHome && !publicPage) return;
    var hero = document.querySelector(isQuote || isHome ? 'main > .hero[data-page="' + (isQuote?'quote':'home') + '"]' : 'main > .hero[data-kind="hero"][data-page]');
    var inner = hero && hero.querySelector('.hero-in');
    if (!inner || document.getElementById('ecc-hero-entry')) return;
    var hs = document.createElement('style');
    hs.textContent = 'main section.hero.ecc-hero-ready{padding-bottom:88px}.hero.ecc-hero-ready .hero-in{display:block}.hero.ecc-hero-ready .hero-txt{max-width:850px}.hero.ecc-hero-ready .hero-txt .lede{margin-bottom:22px}.hero.ecc-hero-home .hero-in{display:block}.hero.ecc-hero-home .hero-txt{max-width:none}.hero.ecc-hero-home .hchips,.hero.ecc-hero-home .hfoot,.hero.ecc-hero-home .hcard{display:none!important}.hero.ecc-hero-home .hero-txt .lede{margin-bottom:24px}.hero.ecc-hero-home #ecc-hero-entry{margin:0 0 20px}.hero.ecc-hero-home .acts{margin:0 0 12px}.hero.ecc-hero-page-wide .hero-in{display:block}.hero.ecc-hero-page-wide .hero-txt{max-width:none}.hero.ecc-hero-page-wide .hero-txt .lede{margin-bottom:24px}.hero.ecc-hero-page-wide #ecc-hero-entry{margin:0 0 20px}.hero.ecc-hero-page-wide.ecc-hide-quote-card .hcard{display:none!important}.hero.ecc-hero-page #ecc-hero-entry{grid-column:1/-1;margin:0 0 20px}' +
      '#ecc-hero-entry{width:100%;max-width:980px;margin:0 0 24px;position:relative;z-index:2}' +
      '#ecc-hero-form{box-sizing:border-box;display:flex;align-items:center;gap:12px;background:#fff;border:1px solid rgba(200,162,74,.7);border-radius:999px;min-height:70px;padding:7px 9px 7px 21px;box-shadow:0 9px 28px rgba(11,16,32,.20);margin:0}' +
      '#ecc-hero-form .ecc-hero-icon{display:block;width:26px;height:26px;color:#64748B;flex:none}' +
      '#ecc-hero-input{box-sizing:border-box;flex:1;min-width:0;width:100%;height:50px;min-height:0;margin:0;padding:0;color:#0B1020;background:none;border:0!important;border-radius:0;font:500 18px/1.3 system-ui,-apple-system,sans-serif;outline:none;box-shadow:none!important}' +
      '#ecc-hero-input::placeholder{color:#64748B;opacity:1}#ecc-hero-form:focus-within{outline:3px solid rgba(200,162,74,.4);outline-offset:3px}' +
      '#ecc-hero-send{box-sizing:border-box;display:grid;place-items:center;flex:none;width:52px;height:52px;min-height:0;border:0;border-radius:50%;background:#0B1020;color:#F3E3B5;cursor:pointer;padding:0;margin:0}#ecc-hero-send:hover{background:#223052}#ecc-hero-send svg{width:23px;height:23px}' +
      '#ecc-hero-entry .ecc-hero-alt{display:inline-block;margin:11px 12px 0;color:#fff;font:500 13px/1.5 system-ui,-apple-system,sans-serif;text-underline-offset:3px;text-shadow:0 1px 3px rgba(0,0,0,.8)}' +
      '@media(max-width:600px){main section.hero.ecc-hero-ready{padding-bottom:68px}#ecc-hero-entry{margin-bottom:20px}#ecc-hero-form{padding:5px 6px 5px 13px;min-height:58px;gap:8px}#ecc-hero-form .ecc-hero-icon{width:20px;height:20px}#ecc-hero-input{font-size:16px;height:44px}#ecc-hero-send{width:44px;height:44px}}@media(max-width:360px){#ecc-hero-form .ecc-hero-icon{display:none}#ecc-hero-form{padding-left:16px}}';
    document.head.appendChild(hs);
    var wrap = document.createElement('div'); wrap.id='ecc-hero-entry';
    var form = document.createElement('form'); form.id='ecc-hero-form'; form.setAttribute('aria-label', ja?'清掃のご相談':'Ask eStreet about your cleaning');
    form.innerHTML = '<svg class="ecc-hero-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11H9l-5 4z"/><path d="M8 9.5h8M8 12.5h5"/></svg><input id="ecc-hero-input" type="text" autocomplete="off" maxlength="1500"><button id="ecc-hero-send" type="submit"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 5l7 7-7 7"/></svg></button>';
    var input=form.querySelector('#ecc-hero-input');
    input.placeholder = ja ? 'ご希望をお聞かせください' : 'Tell us what you need…';
    input.setAttribute('aria-label', ja?'清掃のご希望を入力':'Describe the cleaning you need');
    form.querySelector('button').setAttribute('aria-label', ja?'相談を開始':'Start chat');
    var alt=document.createElement('a'); alt.href='#quote'; alt.className='ecc-hero-alt'; alt.textContent=ja?'見積もりフォームを使う ↓':'Use the quote form instead ↓';
    form.addEventListener('submit',function(e){
      e.preventDefault();
      var val=input.value.trim(); openP(true);
      if(val && !busy){input.value=''; send(val);}
    });
    wrap.appendChild(form);if(isQuote)wrap.appendChild(alt);
    if(isHome){
      var heroText=inner.querySelector('.hero-txt');
      var acts=heroText && heroText.querySelector('.acts');
      if(heroText && acts){heroText.insertBefore(wrap,acts);hero.classList.add('ecc-hero-home');}
      else {inner.appendChild(wrap);}
    } else if(isQuote){inner.appendChild(wrap);hero.classList.add('ecc-hero-ready');}
    else {
      var copy=inner.querySelector('.hero-txt');
      var right=inner.querySelector('.hcard');
      var quoteSel='a[href="'+T.quoteUrl+'"]';
      var duplicate=!!(copy && right && copy.querySelector(quoteSel) && right.querySelector(quoteSel));
      if(copy && (!right || duplicate)){
        var buttons=copy.querySelector('.acts');
        if(buttons)copy.insertBefore(wrap,buttons);else copy.appendChild(wrap);
        hero.classList.add('ecc-hero-page-wide');
        if(duplicate)hero.classList.add('ecc-hide-quote-card');
      }else{inner.appendChild(wrap);hero.classList.add('ecc-hero-page');}
    }
  }
  mountQuoteHero();

  /* A separate, compact navigation section for service and situation pages. */
  function mountServiceTags() {
    if (!/^\/cleaning\/(?:en|ja)(?:\/|\/index\.html)?$/.test(location.pathname)) return;
    var main=document.querySelector('main');
    var hero=main && main.querySelector('.hero[data-page="home"]');
    var est=main && main.querySelector('#estimator');
    if(!hero || !est || est.parentNode!==main || document.getElementById('ecc-service-tags')) return;
    var tags=[["Same-day","当日清掃","services/express-cleaning-tokyo/"],["Emergency","緊急清掃","services/emergency-cleaning/"],["Move-out","退去清掃","services/move-out-cleaning-tokyo/"],["Post-construction","竣工清掃","services/post-construction-cleaning/"],["Deep cleaning","徹底清掃","services/deep-cleaning-tokyo/"],["End of tenancy","退去・原状回復前","solutions/move-out-end-of-tenancy-cleaning-tokyo/"],["Property handover","物件引き渡し前","solutions/pre-handover-cleaning-tokyo/"],["Clutter cleaning","片付け・汚部屋清掃","services/hoarder-cleaning-tokyo/"],["Year-end cleaning","年末の大掃除","solutions/year-end-deep-cleaning-tokyo/"],["House cleaning","ハウスクリーニング","services/standard-cleaning-tokyo/"],["Airbnb / Minpaku","民泊・Airbnb","services/minpaku-cleaning/"],["Office cleaning","オフィス清掃","services/office-cleaning/"]];
    var css=document.createElement('style');
    css.textContent='#ecc-service-tags{padding:18px 0 24px;margin:0 auto}#ecc-service-tags h2{font:700 16px/1.3 system-ui,-apple-system,sans-serif;color:#0B1020;margin:0 0 12px}#ecc-service-tags ul{display:flex;flex-wrap:wrap;gap:8px;list-style:none;padding:0;margin:0}#ecc-service-tags li{margin:0;padding:0}#ecc-service-tags a{display:inline-flex;align-items:center;gap:7px;min-height:42px;padding:8px 13px;border:1px solid #d9dce1;border-radius:999px;background:#fff;color:#16223b;text-decoration:none;font:600 14px/1.25 system-ui,-apple-system,sans-serif;transition:background .15s,border-color .15s}#ecc-service-tags a:hover,#ecc-service-tags a:focus-visible{background:#f6efe0;border-color:#b99b53;text-decoration:underline}#ecc-service-tags a:focus-visible{outline:2px solid #0B1020;outline-offset:2px}#ecc-service-tags svg{width:14px;height:14px;color:#8a6d28;flex:none}@media(max-width:600px){#ecc-service-tags{padding:14px 0 20px}#ecc-service-tags a{font-size:13px;padding:7px 11px;min-height:44px}}';
    document.head.appendChild(css);
    var section=document.createElement('section'); section.className='w'; section.id='ecc-service-tags';section.setAttribute('aria-labelledby','ecc-service-tags-title');
    var title=document.createElement('h2');title.id='ecc-service-tags-title';title.textContent=ja?'サービス・お役立ちガイド':'Explore services & guides';section.appendChild(title);
    var list=document.createElement('ul');
    tags.forEach(function(t){var li=document.createElement('li'),a=document.createElement('a');a.href='/cleaning/'+(ja?'ja':'en')+'/'+t[2];a.textContent=t[ja?1:0];a.insertAdjacentHTML('beforeend','<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>');li.appendChild(a);list.appendChild(li);});
    section.appendChild(list);main.insertBefore(section,est);
  }
  mountServiceTags();

  function updateHumanState(){
    if(!handoff){$('#ecc-h span').textContent=T.sub;$('#ecc-ph').disabled=false;return;}
    var closed=handoff.state==='closed';
    $('#ecc-h span').textContent=closed?(ja?'対応終了':'Conversation closed'):(handoff.state==='human'?(ja?'担当者が対応中':'eStreet team connected'):(ja?'担当者におつなぎしています':'Waiting for our team'));
    $('#ecc-ph').disabled=true;$('#ecc-ph').title=ja?'写真はLINEまたはメールでお送りください':'Send additional photos via LINE or email';
    if(closed){sendBtn.disabled=true;ta.disabled=true;chips.style.display='flex';Array.from(chips.children).forEach(function(el){if(el.id!=='ecc-new-chat')el.hidden=true;});if(!$('#ecc-new-chat')){var x=document.createElement('button');x.id='ecc-new-chat';x.type='button';x.textContent=ja?'新しいお問い合わせ':'Start a new conversation';x.onclick=function(){handoff=null;pendingHuman=null;hist=[];try{sid=secureId().slice(0,24);sessionStorage.setItem('ecChatSid',sid);}catch(e){}saveHandoff();save();ta.disabled=false;sendBtn.disabled=false;x.remove();Array.from(chips.children).forEach(function(el){el.hidden=false;});render();};chips.appendChild(x);}}
  }
  var hbPolling=false;
  function pollHuman(){
    if(!handoff||handoff.state==='closed'||hbPolling||busy||document.hidden||!p.classList.contains('on'))return;
    hbPolling=true;
    hbReq('poll',{after:handoff.cursor||0}).then(function(r){
      if(!r.ok)return;
      var changed=false;
      (r.messages||[]).forEach(function(m){if(!hist.some(function(x){return x.hseq===m.seq;})){hist.push({role:'human',content:m.text,hseq:m.seq});changed=true;}});
      handoff.cursor=Math.max(handoff.cursor||0,r.cursor||0);handoff.state=r.state;saveHandoff();save();
      if(changed)render();else updateHumanState();
    }).catch(function(){}).finally(function(){hbPolling=false;});
  }
  setInterval(pollHuman,8000);
  document.addEventListener('visibilitychange',pollHuman);
  function sendHuman(text){
    if(handoff.state==='closed'){note(ja?'このお問い合わせは終了しました。':'This conversation is closed.');return;}
    if(!pendingHuman||pendingHuman.text!==text){try{pendingHuman={key:secureId(),text:text};}catch(e){note(T.err);return;}}
    busy=true;sendBtn.disabled=true;
    hbReq('message',pendingHuman).then(function(r){
      if(!r.ok)throw new Error('send');
      if(!hist.some(function(m){return m.hkey===pendingHuman.key;}))hist.push({role:'user',content:text,hkey:pendingHuman.key});
      pendingHuman=null;save();render();
    }).catch(function(){ta.value=text;note(ja?'メッセージを送信できませんでした。もう一度お試しください。':'Message not confirmed. Please try again or contact us via email or LINE.');})
      .finally(function(){busy=false;sendBtn.disabled=handoff.state==='closed';pollHuman();});
  }
  function send(text) {
    text = (text || '').trim(); if (!text || busy) return; if(handoff){sendHuman(text);return;}
    busy = true; sendBtn.disabled = true; chips.style.display = 'none'; $('#ecc-support').style.display = 'flex';
    hist.push({ role: 'user', content: text }); save(); add('ecc-u', text);
    var wait = add('ecc-a', '...');
    var x = new XMLHttpRequest(); x.open('POST', API); x.setRequestHeader('Content-Type', 'application/json');
    x.timeout = 70000;
    function fail(m) { wait.textContent = ''; wait.innerHTML = esc(m) + ' <a href="' + T.quoteUrl + '">' + T.quote + '</a>'; hist.pop(); save(); busy = false; sendBtn.disabled = false; }
    x.onload = function () {
      var r; try { r = JSON.parse(x.responseText); } catch (e) { return fail(T.err); }
      if (x.status === 429 || r.code === 'rate') return fail(T.rate);
      if (!r.ok) return fail(T.err);
      wait.innerHTML = fmt(r.reply); hist.push({ role: 'assistant', content: r.reply }); save();
      if (window.esFunnelEvent) window.esFunnelEvent('assistant_engaged','assistant',true);
      if (r.submitted && window.esFunnelEvent) window.esFunnelEvent('generate_lead','assistant',true);
      if (r.handoff && /^[a-f0-9]{32}$/.test(r.handoff.id) && /^[a-f0-9]{64}$/.test(r.handoff.token)) {
        handoff={id:r.handoff.id,token:r.handoff.token,cursor:r.handoff.cursor||0,state:'waiting'};saveHandoff();updateHumanState();
      } else if (r.submitted) note(T.done);
      busy = false; sendBtn.disabled = false; msgsEl.scrollTop = msgsEl.scrollHeight; ta.focus();
    };
    x.onerror = x.ontimeout = function () { fail(T.err); };
    x.send(JSON.stringify({ lang: ja ? 'ja' : 'en', sid: sid, messages: hist, supports_handoff: true }));
  }
  $('#ecc-f').onsubmit = function (e) { e.preventDefault(); var v = ta.value; ta.value = ''; ta.style.height = 'auto'; send(v); };
  ta.addEventListener('keydown', function (e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); $('#ecc-f').requestSubmit(); } });
  ta.addEventListener('input', function () { ta.style.height = 'auto'; ta.style.height = Math.min(90, ta.scrollHeight) + 'px'; });

  /* photos: shrink in the browser, upload, then tell the assistant */
  function shrink(file) {
    return new Promise(function (res) {
      var img = new Image(), u = URL.createObjectURL(file);
      img.onload = function () {
        var s = Math.min(1, 1600 / Math.max(img.width, img.height)), c = document.createElement('canvas');
        c.width = Math.round(img.width * s); c.height = Math.round(img.height * s);
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(u);
        c.toBlob(function (bl) { res(bl || file); }, 'image/jpeg', 0.82);
      };
      img.onerror = function () { res(null); }; img.src = u;
    });
  }
  $('#ecc-ph').onclick = function () { if(!handoff)$('#ecc-fi').click(); };
  $('#ecc-fi').onchange = function () {
    var files = [].slice.call(this.files, 0, 6); this.value = ''; if (!files.length||handoff) return;
    note(T.sending + '...');
    Promise.all(files.map(shrink)).then(function (bl) {
      var fd = new FormData(); fd.append('sid', sid); var n = 0;
      bl.forEach(function (x, i) { if (x) { fd.append('photos[]', x, 'photo' + i + '.jpg'); n++; } });
      if (!n) return;
      var x = new XMLHttpRequest(); x.open('POST', API + '?action=upload');
      x.onload = function () { var r = {}; try { r = JSON.parse(x.responseText); } catch (e) {} if (r.ok && r.saved) { note(T.sent + ' (' + r.saved + ')'); send((ja ? '写真を' : 'I have sent ') + r.saved + (ja ? '枚送りました。' : ' photo(s).')); } };
      x.send(fd);
    });
  };
  if (hist.length) { /* resume quietly */ }
})();

