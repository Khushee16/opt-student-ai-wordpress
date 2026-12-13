/**
 * OPT Student AI — frontend app. Vanilla JS, no jQuery dependency.
 * Globals (provided by the plugin): window.OptSAConfig {ajaxUrl, nonce},
 * window.OPT_SA_I18N, window.OPT_SA_FAQ, window.OptSALogic.
 * No popup on open, no personal dates prefilled, all user data escaped.
 */
(function () {
  'use strict';
  var L = window.OptSALogic;
  var I18N = window.OPT_SA_I18N || {};
  var FAQ = window.OPT_SA_FAQ || [];
  var CONFIG = window.OptSAConfig || {};
  var CODES = ['en','hi','gu','gu-roman','te','ta','mr','bn','pa','ur','ne','zh','es','pt','ko','ja','vi','ar','fr'];
  var CHANGE_TYPES = [
    ['started_job', 'changeStartedJob'], ['ended_job', 'changeEndedJob'],
    ['address', 'changeAddress'], ['employer', 'changeEmployer'], ['other', 'changeOther']
  ];

  var root = null;
  var state = { profile: {}, jobs: [], reports: [], checklist: [] };
  var lang = 'en';
  var notice = '';
  var noticeIsError = false;
  var chat = []; // {role:'user'|'bot', text, sourceLabel, sourceUrl}

  function todayISO() {
    var d = new Date();
    function p(n) { return (n < 10 ? '0' : '') + n; }
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate());
  }
  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function pack() { return I18N[lang] || I18N.en || { name: lang, dir: 'ltr', strings: {}, checklist: {} }; }
  function t(key) {
    var s = (pack().strings || {})[key];
    if (s == null && I18N.en) s = (I18N.en.strings || {})[key];
    return s == null ? key : s;
  }
  /** Fill {n} {date} {limit} (and any other named) placeholders. */
  function fmt(template, vars) {
    return String(template == null ? '' : template).replace(/\{(\w+)\}/g, function (m, k) {
      return vars && vars[k] != null ? String(vars[k]) : m;
    });
  }
  function changeLabel(type) {
    var found = CHANGE_TYPES.filter(function (c) { return c[0] === type; })[0];
    return found ? t(found[1]) : (type || t('changeOther'));
  }
  function safeUrl(u) { return /^https?:\/\//i.test(String(u || '')) ? String(u) : ''; }

  /* ---------------- AJAX ---------------- */
  function post(action, fields) {
    var body = new URLSearchParams();
    body.set('action', action);
    body.set('nonce', CONFIG.nonce || '');
    Object.keys(fields || {}).forEach(function (k) {
      if (fields[k] != null) body.set(k, fields[k]);
    });
    return fetch(CONFIG.ajaxUrl, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString()
    }).then(function (r) { return r.json(); }).then(function (json) {
      if (!json || !json.success) {
        var msg = json && json.data && (json.data.message || json.data);
        throw new Error(typeof msg === 'string' ? msg : t('error'));
      }
      return json.data;
    });
  }
  function applyState(data) {
    if (data && data.profile) {
      state = {
        profile: data.profile || {}, jobs: data.jobs || [],
        reports: data.reports || [], checklist: data.checklist || []
      };
      if (state.profile.language && I18N[state.profile.language]) lang = state.profile.language;
      return true;
    }
    return false;
  }
  function mutate(action, fields) {
    return post(action, fields).then(function (data) {
      applyState(data);
      notice = t('saved'); noticeIsError = false;
      render();
    }).catch(function (e) {
      notice = (e && e.message) || t('error'); noticeIsError = true;
      render();
    });
  }

  /* ---------------- Sections ---------------- */
  function navItems() {
    return [['journey','journey'],['deadlines','deadlines'],['jobs','jobs'],['reports','reports'],
      ['simulator','simulator'],['assistant','assistant'],['checklist','checklist'],['profile','profile']];
  }
  function navLinks() {
    return navItems().map(function (i) {
      return '<a href="#opt-sa-' + i[0] + '" data-nav>' + esc(t(i[1])) + '</a>';
    }).join('');
  }
  function languageOptions() {
    var codes = CODES.filter(function (c) { return I18N[c]; });
    if (!codes.length) codes = Object.keys(I18N);
    return codes.map(function (c) {
      return '<option value="' + esc(c) + '"' + (c === lang ? ' selected' : '') + '>' +
        esc((I18N[c] && I18N[c].name) || c) + '</option>';
    }).join('');
  }

  function journeyHtml() {
    var p = state.profile, today = todayISO();
    var starts = state.jobs.map(function (j) { return j.start_date; }).filter(Boolean).sort();
    var steps = [
      ['programEnd', p.program_end], ['optStart', p.opt_start],
      ['firstJob', starts[0] || null], ['today', today],
      ['optEnd', p.opt_end], ['graceEnd', L.graceEnd(p)]
    ];
    var body = p.opt_start || p.program_end
      ? '<ol class="opt-sa-journey">' + steps.map(function (s, i) {
          var done = s[1] && L.diffDays(s[1], today) >= 0;
          return '<li style="--i:' + i + '" class="' + (s[0] === 'today' ? 'is-today' : done ? 'is-done' : '') + '">' +
            '<span class="opt-sa-dot" aria-hidden="true"></span>' +
            '<strong>' + esc(t(s[0])) + '</strong>' +
            '<span class="opt-sa-date">' + esc(s[1] || '—') + '</span></li>';
        }).join('') + '</ol>'
      : '<p class="opt-sa-empty">' + esc(t('enterDates')) + '</p>';
    return section('journey', t('journey'), body);
  }

  function gaugeHtml() {
    var u = L.unemployment(state.profile, state.jobs, todayISO());
    if (!u) return '<p class="opt-sa-empty">' + esc(t('enterDates')) + '</p>';
    var pct = Math.min(100, Math.round((u.used / u.limit) * 100));
    var zone = pct >= 85 ? 'red' : pct >= 60 ? 'amber' : 'green';
    return '<div class="opt-sa-gauge">' +
      '<div class="opt-sa-gauge-nums"><strong>' + u.used + '</strong> ' + esc(t('daysUsed')) +
      ' · <strong>' + u.remaining + '</strong> ' + esc(t('daysLeft')) +
      ' · ' + u.limit + ' ' + esc(t('days')) + '</div>' +
      '<div class="opt-sa-bar" role="img" aria-label="' + esc(t('unemployment') + ': ' + u.used + ' / ' + u.limit) + '">' +
      '<span class="opt-sa-bar-fill is-' + zone + '" style="width:' + pct + '%"></span></div>' +
      '<p class="opt-sa-note">' + esc(t(state.profile.opt_type === 'stem' ? 'stemNote' : 'unemploymentNote')) + '</p></div>';
  }

  function deadlinesHtml() {
    var today = todayISO();
    var items = L.buildDeadlines(state.profile, state.reports, today, 6);
    if (!items.length) return section('deadlines', t('deadlines'),
      '<p class="opt-sa-empty">' + esc(state.profile.opt_start ? t('noDeadlines') : t('enterDates')) + '</p>');
    var labels = { travel_signature: 'travelExpiry', opt_end: 'optEnd', grace_end: 'graceEnd', stem_validation: 'stemValidation' };
    var cards = items.map(function (d) {
      var diff = L.diffDays(today, d.date); // >0 upcoming, <0 overdue
      var when = diff < 0 ? fmt(t('overdueBy'), { n: -diff, date: d.date })
        : diff === 0 ? t('dueToday') : fmt(t('dueIn'), { n: diff, date: d.date });
      var title = d.kind === 'report'
        ? changeLabel(d.changeType) + ' — ' + fmt(t('reportBy'), { date: d.date, n: 10 })
        : t(labels[d.kind] || d.kind) + (d.months ? ' (' + d.months + ')' : '');
      return '<article class="opt-sa-card' + (diff < 0 ? ' is-overdue' : diff === 0 ? ' is-today' : '') + '">' +
        '<h4>' + esc(title) + '</h4><p class="opt-sa-date">' + esc(d.date) + '</p>' +
        '<p class="opt-sa-when">' + esc(when) + '</p></article>';
    }).join('');
    return section('deadlines', t('deadlines'), '<div class="opt-sa-cards">' + cards + '</div>');
  }

  function section(id, title, body) {
    return '<section class="opt-sa-section opt-sa-section-' + id + '" id="opt-sa-' + id + '">' +
      '<h3>' + esc(title) + '</h3>' + body + '</section>';
  }
  function field(label, input) {
    return '<label class="opt-sa-field"><span>' + esc(label) + '</span>' + input + '</label>';
  }
  function dateInput(name, value, required) {
    return '<input type="date" name="' + name + '" value="' + esc(value || '') + '"' + (required ? ' required' : '') + '>';
  }

  function profileHtml() {
    var p = state.profile;
    return section('profile', t('profile'),
      '<form data-form="profile" class="opt-sa-form">' +
      field(t('programEnd'), dateInput('program_end', p.program_end)) +
      field(t('optStart'), dateInput('opt_start', p.opt_start)) +
      field(t('optEnd'), dateInput('opt_end', p.opt_end)) +
      field(t('optType'), '<select name="opt_type">' +
        '<option value="initial"' + (p.opt_type !== 'stem' ? ' selected' : '') + '>' + esc(t('initialOpt')) + '</option>' +
        '<option value="stem"' + (p.opt_type === 'stem' ? ' selected' : '') + '>' + esc(t('stemOpt')) + '</option></select>') +
      field(t('travelSignature') + ' (' + t('optional') + ')', dateInput('travel_signature', p.travel_signature)) +
      '<button type="submit" class="opt-sa-btn">' + esc(t('save')) + '</button></form>');
  }

  function jobsHtml() {
    var list = state.jobs.length ? '<ul class="opt-sa-list">' + state.jobs.map(function (j) {
      return '<li><div><strong>' + esc(j.employer) + '</strong>' +
        (j.title ? ' · ' + esc(j.title) : '') +
        '<br><span class="opt-sa-date">' + esc(j.start_date) + ' → ' +
        esc(j.end_date || t('current')) + ' · ' + esc(j.hours_per_week) + ' ' + esc(t('hours')) + '</span></div>' +
        '<button type="button" class="opt-sa-btn-ghost" data-delete-job="' + esc(j.id) + '">' + esc(t('delete')) + '</button></li>';
    }).join('') + '</ul>' : '<p class="opt-sa-empty">' + esc(t('enterDates')) + '</p>';
    return section('jobs', t('jobs'), gaugeHtml() + list +
      '<form data-form="job" class="opt-sa-form">' +
      field(t('employer'), '<input name="employer" required>') +
      field(t('jobTitle'), '<input name="title">') +
      field(t('startDate'), dateInput('start_date', '', true)) +
      field(t('endDate') + ' (' + t('optional') + ')', dateInput('end_date', '')) +
      field(t('hours'), '<input type="number" name="hours_per_week" min="0" max="168" step="0.5" required>') +
      '<button type="submit" class="opt-sa-btn">' + esc(t('add')) + '</button></form>');
  }

  function reportsHtml() {
    var list = state.reports.length ? '<ul class="opt-sa-list">' + state.reports.map(function (r) {
      var due = r.change_date ? L.addDays(r.change_date, 10) : '';
      return '<li><div><strong>' + esc(changeLabel(r.change_type)) + '</strong>' +
        '<br><span class="opt-sa-date">' + esc(r.change_date) + ' · ' +
        esc(r.reported_date ? t('reported') + ' ' + r.reported_date
          : t('notReported') + ' · ' + fmt(t('reportBy'), { date: due, n: 10 })) + '</span>' +
        (r.notes ? '<br>' + esc(r.notes) : '') + '</div><span class="opt-sa-actions">' +
        (r.reported_date ? '' : '<button type="button" class="opt-sa-btn-ghost" data-mark-report="' + esc(r.id) + '">' + esc(t('markReported')) + '</button>') +
        '<button type="button" class="opt-sa-btn-ghost" data-delete-report="' + esc(r.id) + '">' + esc(t('delete')) + '</button></span></li>';
    }).join('') + '</ul>' : '<p class="opt-sa-empty">' + esc(t('noDeadlines')) + '</p>';
    var options = CHANGE_TYPES.map(function (c) {
      return '<option value="' + c[0] + '">' + esc(t(c[1])) + '</option>';
    }).join('');
    return section('reports', t('reports'), list +
      '<form data-form="report" class="opt-sa-form">' +
      field(t('changeType'), '<select name="change_type">' + options + '</select>') +
      field(t('changeDate'), dateInput('change_date', '', true)) +
      field(t('notes') + ' (' + t('optional') + ')', '<input name="notes">') +
      '<button type="submit" class="opt-sa-btn">' + esc(t('add')) + '</button></form>');
  }

  function simCard(id, titleKey, inputs) {
    return '<form class="opt-sa-card opt-sa-sim" data-sim="' + id + '"><h4>' + esc(t(titleKey)) + '</h4>' +
      inputs + '<button type="submit" class="opt-sa-btn">' + esc(t('simulate')) + '</button>' +
      '<p class="opt-sa-sim-result" aria-live="polite"></p></form>';
  }
  function simulatorHtml() {
    return section('simulator', t('simulator'), '<div class="opt-sa-cards">' +
      simCard('jobLoss', 'whatIfJobLoss', field(t('lastDay'), dateInput('last_day', '', true))) +
      simCard('change', 'whatIfChange', field(t('newJobStart'), dateInput('new_start', '', true))) +
      simCard('travel', 'whatIfTravel', field(t('travelDate'), dateInput('travel_date', '', true))) +
      simCard('late', 'whatIfLate', field(t('changeDate'), dateInput('change_date', '', true))) +
      simCard('gap', 'whatIfGap', field(t('gapDays'),
        '<input type="number" name="gap_days" min="0" step="1" required>')) +
      '</div>');
  }

  function runSimulation(kind, form) {
    var p = state.profile, today = todayISO();
    var val = function (n) { return form.elements[n] ? form.elements[n].value : ''; };
    var u = L.unemployment(p, state.jobs, today);
    var out = '';
    if (kind === 'jobLoss') {
      var last = val('last_day');
      var atLoss = L.unemployment(p, state.jobs, last) || u;
      if (!atLoss) return t('enterDates');
      // Template reads "If work ends on {date}...", so pass the last day itself.
      out = fmt(t('simJobLossResult'),
        { n: atLoss.remaining, date: last, limit: atLoss.limit });
    } else if (kind === 'change') {
      out = fmt(t('simChangeResult'), { n: 10, date: L.addDays(val('new_start'), 10), limit: u ? u.limit : '' });
    } else if (kind === 'travel') {
      var expiry = L.travelExpiry(p);
      if (!expiry) return t('enterDates');
      out = fmt(t('simTravelResult'),
        { n: L.diffDays(val('travel_date'), expiry), date: expiry, limit: u ? u.limit : '' });
    } else if (kind === 'late') {
      var due = L.addDays(val('change_date'), 10);
      out = fmt(t('simLateResult'),
        { n: Math.max(0, L.diffDays(due, today)), date: due, limit: u ? u.limit : '' });
    } else if (kind === 'gap') {
      if (!u) return t('enterDates');
      var gap = parseInt(val('gap_days'), 10) || 0;
      out = fmt(t('simGapResult'), { n: u.used + gap, date: today, limit: u.limit });
    }
    return out + ' ' + t('confirmDSO');
  }

  function assistantHtml() {
    var chips = FAQ.map(function (f) {
      return '<button type="button" class="opt-sa-chip" data-faq="' + esc(f.id) + '">' + esc(f.question) + '</button>';
    }).join('');
    return section('assistant', t('assistant'),
      '<div class="opt-sa-chips">' + chips + '</div>' +
      '<div class="opt-sa-chat" aria-live="polite">' + chatHtml() + '</div>' +
      '<form data-form="chat" class="opt-sa-form opt-sa-chat-form">' +
      '<label class="opt-sa-field"><span>' + esc(t('askQuestion')) + '</span>' +
      '<input name="question" autocomplete="off" required></label>' +
      '<button type="submit" class="opt-sa-btn">' + esc(t('askQuestion')) + '</button></form>');
  }
  function chatHtml() {
    return chat.map(function (m) {
      var url = safeUrl(m.sourceUrl);
      return '<div class="opt-sa-msg is-' + m.role + '"><p>' + esc(m.text) + '</p>' +
        (url ? '<p class="opt-sa-source">' + esc(t('source')) + ': <a href="' + esc(url) +
          '" target="_blank" rel="noopener noreferrer">' + esc(m.sourceLabel || url) + '</a></p>' : '') +
        (m.role === 'bot' ? '<p class="opt-sa-note">' + esc(t('confirmDSO')) + '</p>' : '') + '</div>';
    }).join('');
  }
  function answer(entry, askedText) {
    chat.push({ role: 'user', text: askedText });
    chat.push(entry
      ? { role: 'bot', text: entry.answer, sourceLabel: entry.sourceLabel, sourceUrl: entry.sourceUrl }
      : { role: 'bot', text: t('confirmDSO') });
    var box = root.querySelector('.opt-sa-chat');
    if (box) { box.innerHTML = chatHtml(); box.scrollTop = box.scrollHeight; }
  }
  function matchFaq(question) {
    var q = ' ' + String(question).toLowerCase() + ' ';
    var best = null, bestScore = 0;
    FAQ.forEach(function (f) {
      var score = 0;
      (f.keywords || []).forEach(function (k) {
        if (k && q.indexOf(String(k).toLowerCase()) !== -1) score += String(k).length;
      });
      if (score > bestScore) { bestScore = score; best = f; }
    });
    return bestScore > 0 ? best : null;
  }

  function checklistHtml() {
    var labels = pack().checklist || {};
    var enLabels = (I18N.en && I18N.en.checklist) || {};
    var items = state.checklist.slice().sort(function (a, b) {
      return (a.sort_order || 0) - (b.sort_order || 0);
    });
    var done = items.filter(function (i) { return !!+i.done || i.done === true; }).length;
    var pct = items.length ? Math.round((done / items.length) * 100) : 0;
    var list = items.map(function (i) {
      var isDone = !!+i.done || i.done === true;
      var label = (i.item_key && (labels[i.item_key] || enLabels[i.item_key])) || i.label || i.item_key || '';
      return '<li class="' + (isDone ? 'is-done' : '') + '">' +
        '<label><input type="checkbox" data-toggle-check="' + esc(i.id) + '"' + (isDone ? ' checked' : '') + '> ' +
        '<span>' + esc(label) + '</span></label>' +
        '<button type="button" class="opt-sa-btn-ghost" data-delete-check="' + esc(i.id) + '">' + esc(t('delete')) + '</button></li>';
    }).join('');
    return section('checklist', t('checklist'),
      '<p>' + esc(t('progress')) + ': ' + done + ' / ' + items.length + ' (' + pct + '%)</p>' +
      '<div class="opt-sa-bar"><span class="opt-sa-bar-fill is-green" style="width:' + pct + '%"></span></div>' +
      '<ul class="opt-sa-list opt-sa-checklist">' + list + '</ul>' +
      '<form data-form="checklist" class="opt-sa-form">' +
      field(t('addItem'), '<input name="label" required>') +
      '<button type="submit" class="opt-sa-btn">' + esc(t('add')) + '</button></form>');
  }

  /* ---------------- Render / events ---------------- */
  function closeMenu() {
    document.body.classList.remove('opt-sa-locked');
    var menu = root && root.querySelector('.opt-sa-overlay');
    if (menu) menu.hidden = true;
    var btn = root && root.querySelector('[data-menu-open]');
    if (btn) btn.setAttribute('aria-expanded', 'false');
  }
  function openMenu() {
    var menu = root.querySelector('.opt-sa-overlay');
    if (!menu) return;
    menu.hidden = false;
    document.body.classList.add('opt-sa-locked');
    root.querySelector('[data-menu-open]').setAttribute('aria-expanded', 'true');
    var close = menu.querySelector('[data-menu-close]');
    if (close) close.focus();
  }

  function render() {
    if (!root) return;
    closeMenu();
    root.classList.add('opt-sa');
    root.setAttribute('dir', pack().dir === 'rtl' ? 'rtl' : 'ltr');
    root.setAttribute('lang', lang);
    root.innerHTML =
      '<header class="opt-sa-header">' +
        '<div class="opt-sa-brand"><span class="opt-sa-logo" aria-hidden="true">' +
          '<svg viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 9L12 4 2 9l10 5 10-5z"/><path d="M6 11.5V16c0 1.5 2.7 3 6 3s6-1.5 6-3v-4.5"/><path d="M22 9v5"/></svg></span>' +
          '<strong>' + esc(t('appTitle')) + '</strong></div>' +
        '<nav class="opt-sa-nav" aria-label="' + esc(t('menu')) + '">' + navLinks() + '</nav>' +
        '<label class="opt-sa-lang"><span>' + esc(t('language')) + '</span>' +
          '<select data-language>' + languageOptions() + '</select></label>' +
        '<button type="button" class="opt-sa-menu-btn" data-menu-open aria-expanded="false" aria-label="' + esc(t('menu')) + '">' +
          '<span aria-hidden="true"></span><span aria-hidden="true"></span><span aria-hidden="true"></span></button>' +
      '</header>' +
      '<div class="opt-sa-overlay" hidden role="dialog" aria-modal="true" aria-label="' + esc(t('menu')) + '">' +
        '<div class="opt-sa-overlay-head"><strong>' + esc(t('appTitle')) + '</strong>' +
        '<button type="button" class="opt-sa-close" data-menu-close aria-label="' + esc(t('close')) + '">×</button></div>' +
        '<nav class="opt-sa-overlay-nav">' + navLinks() + '</nav></div>' +
      '<div class="opt-sa-hero"><h2>' + esc(t('appTitle')) + '</h2><p>' + esc(t('tagline')) + '</p>' +
        '<p class="opt-sa-disclaimer">' + esc(t('notLegal')) + '</p></div>' +
      (notice ? '<p class="opt-sa-notice' + (noticeIsError ? ' is-error' : '') + '" role="status">' + esc(notice) + '</p>' : '') +
      journeyHtml() + deadlinesHtml() + jobsHtml() + reportsHtml() +
      simulatorHtml() + assistantHtml() + checklistHtml() + profileHtml() +
      '<footer class="opt-sa-footer"><p class="opt-sa-disclaimer">' + esc(t('notLegal')) + '</p>' +
      '<p>' + esc(t('confirmDSO')) + '</p></footer>';
    notice = '';
    bind();
  }

  function formFields(form) {
    var out = {};
    Array.prototype.forEach.call(form.elements, function (el) {
      if (el.name) out[el.name] = el.value;
    });
    return out;
  }

  function bind() {
    root.querySelector('[data-menu-open]').addEventListener('click', openMenu);
    root.querySelector('[data-menu-close]').addEventListener('click', closeMenu);
    Array.prototype.forEach.call(root.querySelectorAll('[data-nav]'), function (a) {
      a.addEventListener('click', closeMenu); // restores scrolling immediately; anchor still works
    });
    root.querySelector('[data-language]').addEventListener('change', function (e) {
      lang = e.target.value;
      render();
      post('opt_sa_save_language', { language: lang }).then(function (data) {
        if (data && data.profile) { var keep = lang; applyState(data); lang = keep; }
      }).catch(function () { /* language already applied locally */ });
    });

    var actions = {
      profile: 'opt_sa_save_profile', job: 'opt_sa_add_job',
      report: 'opt_sa_add_report', checklist: 'opt_sa_add_checklist'
    };
    Array.prototype.forEach.call(root.querySelectorAll('[data-form]'), function (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var kind = form.getAttribute('data-form');
        if (kind === 'chat') {
          var q = form.elements.question.value.trim();
          if (q) answer(matchFaq(q), q);
          form.reset();
          return;
        }
        var fields = formFields(form);
        if (kind === 'profile') fields.language = lang;
        mutate(actions[kind], fields);
      });
    });
    Array.prototype.forEach.call(root.querySelectorAll('[data-sim]'), function (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        form.querySelector('.opt-sa-sim-result').textContent =
          runSimulation(form.getAttribute('data-sim'), form);
      });
    });
    Array.prototype.forEach.call(root.querySelectorAll('[data-faq]'), function (btn) {
      btn.addEventListener('click', function () {
        var entry = FAQ.filter(function (f) { return String(f.id) === btn.getAttribute('data-faq'); })[0];
        if (entry) answer(entry, entry.question);
      });
    });
    function onClick(attr, fn) {
      Array.prototype.forEach.call(root.querySelectorAll('[' + attr + ']'), function (el) {
        el.addEventListener('click', function () { fn(el.getAttribute(attr)); });
      });
    }
    onClick('data-delete-job', function (id) { mutate('opt_sa_delete_job', { id: id }); });
    onClick('data-delete-report', function (id) { mutate('opt_sa_delete_report', { id: id }); });
    onClick('data-delete-check', function (id) { mutate('opt_sa_delete_checklist', { id: id }); });
    onClick('data-mark-report', function (id) {
      mutate('opt_sa_mark_reported', { id: id, reported_date: todayISO() });
    });
    Array.prototype.forEach.call(root.querySelectorAll('[data-toggle-check]'), function (box) {
      box.addEventListener('change', function () {
        mutate('opt_sa_toggle_checklist',
          { id: box.getAttribute('data-toggle-check'), done: box.checked ? 1 : 0 });
      });
    });
  }

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && document.body.classList.contains('opt-sa-locked')) closeMenu();
  });

  function init() {
    root = document.getElementById('opt-sa-app');
    if (!root || !L) return;
    render();
    if (!CONFIG.ajaxUrl) return;
    post('opt_sa_get_state', {}).then(function (data) {
      applyState(data);
      render();
    }).catch(function () {
      notice = t('error'); noticeIsError = true; render();
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
