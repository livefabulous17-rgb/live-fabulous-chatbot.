(function () {
  'use strict';
  var C = window.LFCB;
  if (!C || document.getElementById('lfcb-root')) return;

  var KEY = 'lfcb_chat_v1';
  var ICON = {
    chat: '<svg viewBox="0 0 24 24" fill="none" style="stroke:var(--gold)" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 20V11.5a8 8 0 0 1 16 0V20z"/><path d="M9 12h6M9 15.5h4"/></svg>',
    close: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg>',
    send: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>'
  };

  /* ---------- State, kept while the visitor moves between pages ---------- */

  var S = load() || fresh();
  var days = [];

  function fresh() { return { log: [], step: 'menu', mode: '', lead: {}, asked: [], token: '', ref: '', open: false, day: -1 }; }
  function load() { try { return JSON.parse(sessionStorage.getItem(KEY)); } catch (e) { return null; } }
  function keep() { try { sessionStorage.setItem(KEY, JSON.stringify(S)); } catch (e) { /* private mode */ } }

  /* ---------- The conversation ----------
     CHANGE THE LEAD QUESTIONS HERE. "ask" is the question, "options" are the buttons.
     Keep the quotes and commas, and do not change the "field" names. */

  var STEPS = {
    service: {
      ask: 'Lovely. What would you like help with?',
      options: ['Full home interiors', 'Modular kitchen and wardrobes', 'Home renovation', 'Design consultation', 'Bespoke furniture', 'Styling and wallpapers', 'Office or shop'],
      field: 'service'
    },
    property: {
      ask: 'What kind of home is it?',
      options: ['2 BHK apartment', '3 BHK apartment', '4 BHK apartment', '5 BHK or larger', 'Builder floor', 'Villa'],
      field: 'property'
    },
    name: { ask: 'May I know your name?', field: 'name', placeholder: 'Your name', auto: 'name' },
    phone: {
      ask: function () { return 'Thank you, ' + first() + '. Which number should we call or WhatsApp you on?'; },
      field: 'phone', placeholder: '10-digit mobile number', auto: 'tel', type: 'tel'
    },
    area: { ask: 'Where is the property? The society or sector is enough.', field: 'area', placeholder: 'For example, Sector 65, Gurgaon', skip: true },
    budget: {
      ask: 'What budget do you have in mind? A rough range helps us suggest the right options.',
      options: ['Under ₹10 lakh', '₹10–25 lakh', '₹25–50 lakh', '₹50 lakh–1 crore', 'Above ₹1 crore', 'Not sure yet'], field: 'budget', skip: true
    },
    start: {
      ask: 'When would you like to start?',
      options: ['As soon as possible', 'In 1–3 months', 'In 3–6 months', 'After possession', 'Just exploring'], field: 'start_when', skip: true
    },
    priority: {
      ask: 'One last thing about your home. What matters most to you?',
      options: ['Stress-free execution', 'Staying within budget', 'On-time handover', 'A luxurious look', 'More storage', 'Comfort for kids, parents or pets'], field: 'priority', skip: true
    }
  };
  var ORDER = {
    plan: ['service', 'property', 'name', 'phone', 'area', 'budget', 'start', 'priority', 'day'],
    call: ['name', 'phone', 'service', 'day'],
    question: ['name', 'phone', 'done'],
    fix: ['name', 'phone', 'done']
  };

  function first() { return (S.lead.name || '').split(' ')[0]; }
  function bot(text) { S.log.push({ w: 'bot', t: text }); }
  function me(text) { S.log.push({ w: 'me', t: text }); }

  function go(step) {
    S.step = step;
    if (step === 'done') return finish();
    if (step === 'day') return askDay();
    var d = STEPS[step];
    if (d) bot(typeof d.ask === 'function' ? d.ask() : d.ask);
    draw();
  }

  function begin(mode) {
    S.mode = mode;
    next(null);
  }

  // Moves on to the next question that has not been answered yet.
  function next(from) {
    var order = ORDER[S.mode], i = from ? order.indexOf(from) + 1 : 0;
    for (; i < order.length; i++) {
      var d = STEPS[order[i]];
      if (d && S.mode !== 'fix' && S.lead[d.field]) continue;
      return go(order[i]);
    }
    go('done');
  }

  function answer(text) {
    var step = S.step, d = STEPS[step];
    if (step === 'name') text = text.replace(/^(hi|hello|hey)?[\s,]*(my name is|i am|i'm|this is)\s+/i, '');
    if (step === 'phone') {
      var p = phone(text);
      if (!p) return draw('Please enter a 10-digit Indian number. For numbers outside India, start with + and the country code.');
      text = p;
    }
    S.lead[d.field] = text;
    me(text);
    if (step === 'service' && text === 'Office or shop') S.lead.property = 'Commercial';
    if (S.lead.phone && step !== 'phone') save(false);
    if (step === 'phone') save(false);
    next(step);
  }

  function phone(raw) {
    raw = raw.trim();
    var n = raw.replace(/\D/g, ''), plus = raw.charAt(0) === '+', india = n.slice(0, 2) === '91';
    var m = n.match(/^(?:91|0)?([6-9]\d{9})$/);
    if (m && !(plus && !india)) return m[1];
    if (plus && !india && /^[1-9]\d{7,14}$/.test(n)) return '+' + n;
    return '';
  }

  function askDay() {
    S.day = -1;
    draw();
    fetch(C.api + 'slots', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (r) {
      days = r.days || [];
    }, function () { days = []; }).then(function () {
      if (S.step !== 'day') return;
      if (!days.length) return go('done');
      bot('Would you like to book a call with us? Please pick a day.');
      draw();
    });
  }

  function pickTime(t) {
    me(t.label);
    S.lead.call_at = t.value;
    S.lead.call_text = days[S.day].full + ', ' + t.label;
    draw(null, true);
    save(true).then(function (r) {
      if (r === 'slot_taken') {
        delete S.lead.call_at; delete S.lead.call_text;
        bot('Sorry, someone has just taken that time. Please choose another.');
        return askDay();
      }
      go('done');
    });
  }

  function finish() {
    var go2 = function () {
      var L = S.lead;
      if (S.saved) {
        bot('Thank you, ' + first() + '. Your details are with us.' + (L.call_text ? '\nWe have noted your call for ' + L.call_text + ' (India time).' : '\nWe will get back to you soon.'));
        if (C.whatsapp) bot('You can also send your details on WhatsApp, so our chat is ready when we speak.');
      } else {
        bot('Sorry, I could not save your details just now. Please send them to us on WhatsApp with the button below.');
      }
      S.step = 'done';
      draw();
    };
    if (S.lead.call_at && S.saved && S.mode !== 'fix') return go2();
    draw(null, true);
    save(true).then(go2);
  }

  /* ---------- Saving. Sends everything each time, so a failed save is repaired by the next one. ---------- */

  var queue = Promise.resolve();
  function save(completed) {
    queue = queue.then(function () {
      var body = { token: S.token, completed: completed, questions: S.asked, page: location.origin + location.pathname, website: trap.value };
      Object.keys(S.lead).forEach(function (k) { if (k !== 'call_text') body[k] = S.lead[k]; });
      return fetch(C.api + 'lead', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), keepalive: true })
        .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
        .then(function (r) {
          if (!r.ok) { if (r.j.code !== 'slot_taken') S.saved = false; keep(); return r.j.code || 'error'; }
          S.token = r.j.token; S.ref = r.j.ref; S.saved = true; keep();
          return 'ok';
        })
        .catch(function () { S.saved = false; keep(); return 'error'; });
    });
    return queue;
  }

  function waLink() {
    var L = S.lead, rows = [
      'Hello Live Fabulous, I am ' + (L.name || 'writing from your website') + '.',
      L.phone && 'Phone: ' + L.phone, L.service && 'Looking for: ' + L.service, L.property && 'Property: ' + L.property,
      L.area && 'Location: ' + L.area, L.budget && 'Budget: ' + L.budget, L.start_when && 'Start: ' + L.start_when,
      L.priority && 'Most important: ' + L.priority, L.call_text && 'Call requested: ' + L.call_text, S.ref && 'Ref: ' + S.ref
    ];
    return 'https://wa.me/' + C.whatsapp + '?text=' + encodeURIComponent(rows.filter(Boolean).join('\n'));
  }

  /* ---------- Questions ---------- */

  function match(text) {
    var t = ' ' + text.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ') + ' ', best = null, top = 0;
    C.faqs.forEach(function (f) {
      var score = 0;
      f.k.forEach(function (k) { if (t.indexOf(' ' + k + ' ') > -1) score += k.length > 4 ? 2 : 1; });
      if (t.trim() === f.q.toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim()) score = 99;
      if (score > top) { top = score; best = f; }
    });
    return best;
  }

  function question(text) {
    var f = match(text), back = STEPS[S.step] ? S.step : '';
    me(text);
    if (S.asked.length < 12 && S.asked.indexOf(text) < 0) S.asked.push(text);
    if (f) bot(f.a);
    else bot("That is a good question, and I don't want to guess the answer." + (back ? ' I have noted it for our team.' : S.lead.phone ? ' I have noted it for our team, and they will reply to you.' : ' Share your number and our team will reply to you.'));
    if (S.lead.phone) save(false);
    if (back) return go(back);
    S.step = f || S.lead.phone ? 'faq' : 'unknown';
    draw();
  }

  /* ---------- Screen ---------- */

  var host = document.createElement('div');
  host.id = 'lfcb-root';
  var sh = host.attachShadow({ mode: 'open' });
  sh.innerHTML = '<link rel="stylesheet" href="' + C.css.replace(/"/g, '&quot;') + '">' +
    '<div class="root ' + C.side + '" style="visibility:hidden">' +
    '<button class="launch" type="button" aria-haspopup="dialog">' + ICON.chat + '<span>Chat with us</span></button>' +
    '<section class="panel" role="dialog" aria-label="Chat with Live Fabulous" hidden>' +
    '<header class="head"><div><strong>Live Fabulous</strong><span>Happy homes begin here</span></div><button type="button" class="x" aria-label="Close chat">' + ICON.close + '</button></header>' +
    '<div class="log" role="log" aria-live="polite" tabindex="0"></div>' +
    '<form class="form" novalidate><p class="err" role="alert" hidden></p><div class="bar"><input class="in" autocomplete="off" maxlength="200"><button class="send" aria-label="Send">' + ICON.send + '</button></div><p class="note" hidden></p>' +
    '<div class="trap" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div></form>' +
    '</section></div>';
  var $ = function (q) { return sh.querySelector(q); };
  var root = $('.root'), launch = $('.launch'), panel = $('.panel'), log = $('.log'), form = $('.form'), input = $('.in'), err = $('.err'), note = $('.note'), trap = $('.trap input');
  // Nothing is shown until the styles are in.
  $('link').addEventListener('load', function () { root.style.visibility = ''; });

  // Adds text to a bubble and turns web addresses into links.
  function fill(el, text) {
    text.split(/(https?:\/\/[^\s]+)/).forEach(function (part) {
      if (/^https?:\/\//.test(part)) {
        var a = document.createElement('a');
        a.href = part; a.textContent = part.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, '');
        a.target = '_blank'; a.rel = 'noopener';
        el.appendChild(a);
      } else el.appendChild(document.createTextNode(part));
    });
  }

  function chips(list) {
    var box = document.createElement('div');
    box.className = 'chips';
    list.forEach(function (c) {
      var b = document.createElement('button');
      b.type = 'button'; b.textContent = c[0];
      if (c[2]) b.className = 'quiet';
      b.addEventListener('click', function () { c[1](); focus(); });
      box.appendChild(b);
    });
    log.appendChild(box);
  }

  function says(text, fn) { return [text, function () { me(text); fn(); }]; }
  var toMenu = ['Main menu', function () { S.step = 'menu'; draw(); }, true];

  function options() {
    var d = STEPS[S.step], list = [];
    if (d) {
      (d.options || []).forEach(function (o) { list.push([o, function () { answer(o); }]); });
      if (d.skip) list.push(['Skip', function () { me('Skip'); next(S.step); }, true]);
      return list;
    }
    switch (S.step) {
      case 'menu':
        return [
          says('Plan my home', function () { begin('plan'); }),
          says('Book a call', function () { begin('call'); }),
          ['Ask a question', function () { me('Ask a question'); bot('Of course. Pick one of these, or type your own.'); S.step = 'faq'; draw(); }],
          ['Vendor or job enquiry', function () { me('Vendor or job enquiry'); bot('Thank you for thinking of us. Please email your profile or catalogue to ' + C.email + ' and our team will look at it.'); S.step = 'vendor'; draw(); }]
        ];
      case 'faq':
        C.faqs.forEach(function (f) { if (S.asked.indexOf(f.q) < 0) list.push([f.q, function () { question(f.q); }]); });
        list = S.asked.length ? list.slice(0, 3) : list.slice(0, 6);
        if (!S.ref) list.unshift(says('Plan my home', function () { begin('plan'); }), says('Book a call', function () { begin('call'); }));
        if (!S.asked.length) list = list.filter(function (c) { return c[0] !== 'Plan my home' && c[0] !== 'Book a call'; });
        return list.concat([toMenu]);
      case 'unknown':
        return [says('Share my number', function () { begin('question'); }), ['Ask something else', function () { me('Ask something else'); S.step = 'faq'; draw(); }], toMenu];
      case 'vendor':
        return [toMenu];
      case 'day':
        if (S.day < 0) {
          days.forEach(function (x, i) { list.push([x.label, function () { me(x.label); S.day = i; bot('And what time suits you? These are India times.'); draw(); }]); });
          if (days.length) list.push(['No call for now', function () { me('No call for now'); go('done'); }, true]);
        } else {
          days[S.day].times.forEach(function (t) { list.push([t.label, function () { pickTime(t); }]); });
          list.push(['Choose another day', function () { S.day = -1; draw(); }, true]);
        }
        return list;
      case 'done':
        if (!S.lead.call_at && S.saved) list.push(says('Book a call', function () { begin('call'); }));
        list.push(['Ask a question', function () { me('Ask a question'); S.step = 'faq'; draw(); }]);
        list.push(['Correct my name or number', function () { me('Correct my name or number'); begin('fix'); }, true]);
        return list;
    }
    return list;
  }

  function draw(error, busy) {
    if (!S.log.length) bot(C.greeting);
    log.textContent = '';
    S.log.slice(-60).forEach(function (m) {
      var el = document.createElement('div');
      el.className = 'msg ' + m.w;
      if (m.w === 'bot') fill(el, m.t); else el.textContent = m.t;
      log.appendChild(el);
    });
    if (S.step === 'done' && !busy && C.whatsapp) {
      var a = document.createElement('a');
      a.className = 'wa'; a.href = waLink(); a.target = '_blank'; a.rel = 'noopener'; a.textContent = 'Send my details on WhatsApp';
      log.appendChild(a);
    }
    if (!busy) chips(options());

    var d = STEPS[S.step] || {};
    var typing = !busy && S.step !== 'day' && S.step !== 'vendor';
    form.hidden = !typing;
    input.placeholder = d.placeholder || (d.options ? 'Or type your answer' : 'Type your question');
    input.setAttribute('aria-label', input.placeholder);
    input.type = d.type || 'text';
    input.name = d.auto || 'message';
    input.autocomplete = d.auto || 'off';
    err.hidden = !error; err.textContent = error || '';
    note.hidden = S.step !== 'phone';
    if (S.step === 'phone') {
      note.textContent = 'We use your number only to contact you about your enquiry. ';
      if (C.privacy) { var p = document.createElement('a'); p.href = C.privacy; p.target = '_blank'; p.rel = 'noopener'; p.textContent = 'Privacy policy'; note.appendChild(p); }
    }
    log.scrollTop = log.scrollHeight;
    keep();
  }

  function focus() {
    // On phones, only open the keyboard when there is something to type.
    var d = STEPS[S.step];
    if (!form.hidden && (d ? !d.options : innerWidth > 520)) input.focus();
    else log.focus({ preventScroll: true });
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var text = input.value.trim().replace(/\s+/g, ' ');
    if (!text) return;
    input.value = '';
    var d = STEPS[S.step];
    if (!d || (S.step !== 'phone' && /\?$/.test(text))) question(text);
    else { answer(text); if (!err.hidden) input.value = text; }
    focus();
  });

  function open() {
    S.open = true; panel.hidden = false; launch.hidden = true;
    if (S.step === 'day') askDay(); else draw();
    focus();
  }
  function close() { S.open = false; panel.hidden = true; launch.hidden = false; keep(); launch.focus(); }

  launch.addEventListener('click', open);
  $('.x').addEventListener('click', close);
  panel.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
  // Any button or link on the site that points to #lf-chat opens the chat.
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href$="#lf-chat"]');
    if (a) { e.preventDefault(); open(); }
  });

  document.body.appendChild(host);
  // Carry on after a page change on a computer. On a phone it would cover the page they just opened.
  if (S.open && innerWidth > 520) { panel.hidden = false; launch.hidden = true; if (S.step === 'day') askDay(); else draw(); }
})();
