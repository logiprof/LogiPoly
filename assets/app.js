/* LogiPoly – appli des joueurs (sans dépendance). */
(function () {
  'use strict';
  var CFG = window.LP_CFG || {};
  // Langue de l'appli (fr, de, it) : celle de la partie, choisie par l'enseignant. Textes traduits dans LP_I18N (data/i18n-app.json).
  var LANG = /^(de|it)$/.test(CFG.lang || '') ? CFG.lang : 'fr';
  // 1.15.0 (alpEDIA 0.11.5) : langue choisie sur ce téléphone (?lang=) : elle reste, même si la partie est dans une autre langue.
  var EXPLICIT = (function () { try { return new URLSearchParams(location.search).has('lang'); } catch (e) { return false; } })();
  var I18N = window.LP_I18N || {};
  function _t(s) { var d = LANG !== 'fr' && I18N[s]; return (d && d[LANG]) || s; }
  function _tn(n, one, many) { return _t(n > 1 ? many : one); }
  function setLang(l, code) {
    var u = new URL(location.href); u.searchParams.set('lang', l);
    if (code) u.searchParams.set('code', code);
    location.replace(u.toString());
  }
  var root = document.getElementById('lp-app');
  var KEY = 'lp_session_v1';
  var ICONS = {
    q: '<path d="M4 5h16v11H9l-5 4z"/><path d="M10 9.5a2 2 0 1 1 2.6 1.9c-.4.2-.6.5-.6.9V13"/><path d="M12 15.6v.01"/>',
    bulb: '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2.1h5c0-.9.4-1.6 1-2.1A6 6 0 0 0 12 3z"/>',
    bolt: '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
    back: '<path d="M15 5l-7 7 7 7"/>',
    help: '<circle cx="12" cy="12" r="9.5"/><path d="M9.3 9.2a2.8 2.8 0 0 1 5.4 1c0 1.9-2.7 2.4-2.7 4"/><path d="M12 17.6v.01"/>',
    bag: '<path d="M3 7h18l-2 13H5z"/><path d="M8 7a4 4 0 0 1 8 0"/>',
    lock: '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    plus: '<path d="M12 5v14M5 12h14"/>',
    down: '<path d="M12 4v11"/><path d="M7 10l5 5 5-5"/><path d="M5 20h14"/>',
    bank: '<path d="M3 10l9-6 9 6"/><path d="M5 10v8M9.5 10v8M14.5 10v8M19 10v8"/><path d="M3 21h18"/>',
    skip: '<path d="M5 5l10 7-10 7zM19 5v14"/>',
    dice: '<rect x="3.5" y="3.5" width="17" height="17" rx="4"/><circle cx="8.5" cy="8.5" r="1.2" fill="currentColor"/><circle cx="12" cy="12" r="1.2" fill="currentColor"/><circle cx="15.5" cy="15.5" r="1.2" fill="currentColor"/>',
    swords: '<path d="M14.5 17.5L3 6V3h3l11.5 11.5"/><path d="M13 19l6-6M16 16l4 4M19 21l2-2"/><path d="M9.5 17.5L21 6V3h-3L6.5 14.5"/><path d="M11 19l-6-6M8 16l-4 4M5 21l-2-2"/>',
    flag: '<path d="M5 21V4"/><path d="M5 4h12l-2 4 2 4H5"/>',
    house: '<path d="M3 10l9-6 9 6v10H3z"/><path d="M8 14h4v4H8zM12 14h4v4h-4zM10 10h4v4h-4z"/>'
  };
  var S = load();
  var D = null;          // dernier état reçu du serveur
  var screen = 'join';
  var Q = null;          // question en cours d'affichage
  var C = null;          // carte Chance en cours d'affichage
  var battleSeen = [];
  /* Fin de tour automatique : 10 s après une réponse ou un achat, si c'est mon tour. */
  var autoEnd = 0, autoT = null;
  function endLeft() { return Math.max(0, Math.ceil((autoEnd - Date.now()) / 1000)); }
  function armEnd() {
    if (!myTurn()) return;
    autoEnd = Date.now() + 10000; clearInterval(autoT);
    if (screen === 'home' && !document.querySelector('.autoend') && !document.querySelector('.modal')) { var y0 = window.scrollY; render('home', { top: false }); window.scrollTo(0, y0); }
    autoT = setInterval(function () {
      if (!autoEnd) { clearInterval(autoT); return; }
      document.querySelectorAll('[data-cd]').forEach(function (el) { el.textContent = endLeft(); });
      if (endLeft() <= 0) { stopEnd(); if (myTurn() && !busy) act('tour', { op: 'fin', de: D.tour }); }
    }, 250);
  }
  function stopEnd() { autoEnd = 0; clearInterval(autoT); autoT = null; var n = document.querySelector('.autoend'); if (n) n.remove(); }
  var poll = null, tick = null, busy = false, lastSig = '', myTitles = null, lastTour = null;

  function svg(n, color, w) {
    return '<svg aria-hidden="true" viewBox="0 0 24 24" width="' + (w || 22) + '" height="' + (w || 22) + '" fill="none" stroke="' + (color || '#fff') + '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' + (ICONS[n] || '') + '</svg>';
  }
  function esc(t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function load() { try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; } }
  function save() { try { localStorage.setItem(KEY, JSON.stringify(S)); } catch (e) {} }

  function api(path, body) {
    body = body || {};
    if (S.jeton && !body.jeton) body.jeton = S.jeton;
    return fetch(CFG.rest + '/' + path, {
      method: _t('POST'), headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), credentials: 'omit', cache: 'no-store'
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (d) {
        if (!r.ok) { var e = new Error(d.message || _t('Erreur réseau')); e.status = r.status; e.code = d.code; throw e; }
        return d;
      });
    });
  }
  function toast(msg) {
    var t = document.createElement('div'); t.className = 'toast'; t.setAttribute('role', 'status'); t.textContent = msg; document.body.appendChild(t);
    setTimeout(function () { t.remove(); }, 3200);
  }
  function fail(e) {
    if (e && e.status === 410 && S.jeton && screen !== 'end') {
      api('state').then(function (d) { if (d.fin) { D = d; stopPoll(); closeModal(); go('end'); } else { fail({ status: 401, message: e.message }); } }).catch(function () { var c = S.code; S = { code: c }; save(); stopPoll(); render('join', { error: e.message }); });
      return;
    }
    if (e && (e.status === 401 || e.status === 410)) {
      var code = S.code; S = { code: e.status === 410 ? '' : code }; save(); stopPoll();
      render('join', { error: e.message }); return;
    }
    toast(e && e.message ? e.message : _t('Connexion impossible, réessaie.'));
  }
  function keepAwake() {
    try { if ('wakeLock' in navigator) navigator.wakeLock.request('screen').catch(function () {}); } catch (e) {}
  }
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible' && S.jeton) { keepAwake(); refresh(); } });

  function me() { return (D && D.moi) || {}; }
  function players() { return (D && D.joueurs) || []; }
  function player(id) { return players().filter(function (j) { return j.id === id; })[0]; }
  function myTurn() { return D && D.tour === me().id; }
  function banker() { return players().filter(function (j) { return j.banquier; })[0]; }
  function hand(action) { return (me().main || []).filter(function (c) { return !action || c.action === action; }); }

  /* ------------------------------------------------------------ Entrée */

  function logo(big) {
    return '<img class="lp-logo-img' + (big ? _t(' big') : '') + '" src="' + esc(CFG.logo) + '" alt="logiPOLY">';
  }
  // Texte lisible sur la couleur du groupe (noir sur jaune, blanc sinon).
  function ink(hex) {
    var h = String(hex || '#888').replace('#', ''); if (h.length === 3) h = h.replace(/./g, '$&$&');
    var n = parseInt(h, 16), r = (n >> 16) & 255, g = (n >> 8) & 255, b = n & 255;
    var L = function (c) { c /= 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
    var lum = 0.2126 * L(r) + 0.7152 * L(g) + 0.0722 * L(b);
    return lum > 0.4 ? '#1B1E22' : '#fff';
  }
  function logoTag(t, cls) {
    // 1.15.0 : entreprise floutée : un faux nom flou à la place du logo (le vrai nom n'arrive jamais au téléphone).
    if (t.flou) return '<span class="lg flou ' + (cls || '') + '" aria-hidden="true"><b>' + esc(t.flou_nom || '') + '</b></span>';
    if (!t.logo) return '';
    return '<span class="lg ' + (cls || '') + (t.type === 'service' ? _t(' svc') : '') + '"><img src="' + esc(t.logo) + '" alt="" loading="lazy"></span>';
  }

  function viewEnd() {
    var d = D || {}, p = d.partie || {};
    return '<div class="join end"><div class="hero">' + logo(true) + '<span style="color:#C9CDD3">' + esc(p.nom || '') + (p.table ? _t(' · plateau ') + esc(p.table) : '') + '</span></div>' +
      _t('<div class="card" style="display:flex;flex-direction:column;gap:12px;text-align:center"><h1 class="disp" style="margin:4px 0 0;font-size:26px;font-weight:800">Partie terminée</h1>') +
      '<p style="margin:0;color:#4A4F57">' + (d.nb ? '<b>' + esc(d.nb) + _tn(d.nb, '</b> question vue', '</b> questions vues') + _t(' sur ce plateau. Le PDF les reprend toutes, avec les réponses : garde-le pour réviser.') : _t('Aucune question n\'a été tirée sur ce plateau.')) + '</p>' +
      viewRanking(d) +
      (d.pdf ? '<a class="btn yellow full dl" href="' + esc(d.pdf) + '" target="_blank" rel="noopener" download>' + svg('down', '#1B1E22', 20) + _t(' Télécharger le PDF des questions</a>') : _t('<p class="muted">Le PDF n\'a pas pu être créé : demande-le à ton enseignant.</p>')) +
      _t('<p class="muted" style="margin:0;font-size:13px">Ton enseignant a aussi ce document. Le lien reste disponible 14 jours.</p>') +
      _t('<button class="btn full" data-a="leave">Fermer</button></div>') + strip() + '</div>';
  }
  // Classement de fin : le banquier saisit l'argent (billets) de chacun ; ensuite rang, fortune et diplôme dans le PDF.
  var endPoll = null;
  function money(v) { return v === null || v === undefined ? '–' : String(v).replace(/\B(?=(\d{3})+(?!\d))/g, '’') + ' $'; }
  function viewRanking(d) {
    var rk = d.classement || {}, js = rk.joueurs || [];
    clearTimeout(endPoll);
    if (!js.length) return '';
    if (!rk.complet && !(d.moi && d.moi.banquier)) endPoll = setTimeout(function () { if (screen === 'end') api('state').then(function (x) { if (x.fin) { D = x; render('end', { top: false }); } }).catch(function () {}); }, 6000);
    if (!rk.complet && d.moi && d.moi.banquier) {
      return '<form class="argent" data-f="argent" style="text-align:left">' + _t('<h2 style="margin:6px 0 4px;font-size:18px">Classement : l\'argent de chacun</h2><p class="muted" style="margin:0 0 8px;font-size:14px">Chacun compte ses billets. Tape le total de chaque joueur : l\'appli ajoute ses titres (prix d\'achat) et fait le classement et le diplôme du PDF.</p>') +
        js.map(function (x) { return '<label class="arow"><i style="background:' + esc(x.couleur) + '"></i><span>' + esc(x.prenom) + '<small>' + _t('titres : ') + money(x.titres) + '</small></span><input type="text" inputmode="numeric" pattern="[0-9’\' ]*" name="' + x.id + '" value="' + (x.argent === null ? (x.estime === null || x.estime === undefined ? '' : x.estime) : x.argent) + '" placeholder="0" required aria-label="' + esc(x.prenom) + '"> $</label>'; }).join('') +
        _t('<button class="btn teal full" type="submit">Valider le classement</button></form>');
    }
    if (!rk.complet) return _t('<p class="muted" style="margin:0">Le banquier saisit l\'argent de chacun pour le classement…</p>');
    return '<div class="rank-end">' + js.map(function (x) {
      return '<div class="rk' + (x.rang === 1 ? ' first' : '') + (d.moi && x.id === d.moi.id ? ' me' : '') + '"><b class="n">' + x.rang + '</b><i style="background:' + esc(x.couleur) + '"></i><span>' + esc(x.prenom) + '<small>' + money(x.argent) + _t(' + titres ') + money(x.titres) + ' · ' + x.justes + '/' + x.vues + _t(' justes') + '</small></span><b>' + money(x.fortune) + '</b></div>';
    }).join('') + '</div>' + (d.moi && d.moi.banquier ? _t('<button class="linkbtn" data-a="argentedit">Corriger l\'argent</button>') : '');
  }
  function strip() {
    return '<div class="gstrip" aria-hidden="true">' + ['#591139', '#24BAED', '#E93B7A', '#F17F27', '#E73C2A', '#FEE906', '#08A45A'].map(function (c) { return '<i style="background:' + c + '"></i>'; }).join('') + '</div>';
  }

  function viewJoin(opt) {
    var code = (S.code || CFG.code || '').toUpperCase();
    return '<div class="join"><div class="hero">' + logo(true) + _t('<p style="margin:0;color:#C9CDD3">Les cartes du jeu sur ton téléphone</p></div>') +
      (opt && opt.error ? '<div class="err" role="alert">' + esc(opt.error) + '</div>' : '') +
      _t('<form id="f-join" class="card" style="display:flex;flex-direction:column;gap:12px"><label class="field">Code du plateau<input class="code" id="code" maxlength="4" autocomplete="off" autocapitalize="characters" inputmode="text" value="') + esc(code) + '" placeholder="ABCD" required></label>' +
      _t('<button class="btn dark full" type="submit">Rejoindre le plateau</button><p class="muted" style="margin:0;font-size:13px">Le code est écrit sur la fiche posée sur le plateau. Tu peux aussi scanner son QR code.</p></form>') +
      '<nav class="langs" aria-label="Langue · Sprache · Lingua">' + [['fr', 'Français'], ['de', 'Deutsch'], ['it', 'Italiano']].map(function (l) {
        return '<button type="button" data-a="lang" data-l="' + l[0] + '" lang="' + l[0] + '"' + (l[0] === LANG ? ' aria-current="true"' : '') + '>' + l[1] + '</button>';
      }).join('') + '</nav></div>';
  }

  function viewRegister(j) {
    var taken = {}; (j.joueurs || []).forEach(function (p) { taken[p.couleur] = p; });
    var full = (j.joueurs || []).length >= j.max;
    var html = '<div class="join"><div class="hero">' + logo(true) + '<b class="disp" style="font-size:20px">' + esc(j.partie.nom) + _t('</b><span style="color:#C9CDD3">Plateau ') + esc(j.partie.table) + ' · ' + esc(j.partie.code) + '</span></div>';
    if ((j.joueurs || []).length) {
      html += _t('<div class="card"><p class="sec-title" style="margin:0 0 8px">Déjà sur le plateau</p><div class="list">') + j.joueurs.map(function (p) {
        return '<button class="tline" data-a="reclaim" data-id="' + p.id + '" data-n="' + esc(p.prenom) + '"><span class="bar" style="background:' + esc(p.hex) + '"></span><span class="n">' + esc(p.prenom) + (p.banquier ? _t(' <span class="bk">banquier</span>') : '') + _t('</span><span class="r">C\'est moi</span></button>');
      }).join('') + _t('</div><p class="muted" style="margin:8px 0 0;font-size:12px">Tu as changé de téléphone ? Touche ton prénom pour reprendre ta place.</p></div>');
    }
    if (full) {
      html += _t('<div class="err">Ce plateau a déjà ') + j.max + _t(' joueurs.</div>');
    } else {
      html += _t('<form id="f-reg" class="card" style="display:flex;flex-direction:column;gap:12px"><label class="field">Ton prénom<input id="prenom" maxlength="30" autocomplete="given-name" required></label><div class="field">Couleur de ton pion<div class="colors" role="radiogroup">') +
        j.couleurs.map(function (c) {
          var t = taken[c.key];
          return '<button type="button" class="color" role="radio" aria-checked="false" data-a="color" data-c="' + c.key + '"' + (t ? _t(' disabled aria-label="') + esc(c.label + _t(', pris par ') + t.prenom) + '"' : '') + '><i style="background:' + c.hex + '"></i>' + esc(c.label) + '</button>';
        }).join('') + '</div></div>' + ((j.joueurs || []).some(function (p) { return p.banquier; }) ? '' : _t('<label class="check"><input type="checkbox" id="banquier"><span><b>Je suis le banquier</b><small>Tu vends les titres, tu gères les hypothèques, et tu joues aussi.</small></span></label>')) + _t('<button class="btn dark full" type="submit">Entrer dans la partie</button></form>');
    }
    html += _t('<button class="linkbtn" data-a="leave">Changer de plateau</button></div>');
    return html;
  }

  /* ------------------------------------------------------------ Accueil */

  function head() {
    var p = (D && D.partie) || {};
    return '<header class="lp-head">' + logo() + _t('<span class="info">Plateau ') + esc(p.table) + '<br>' + esc(p.code) + '</span><button class="icon-btn" data-a="rules" aria-label="Règles et aide">' + svg('help', '#fff', 24) + '</button></header>';
  }

  function chips() {
    return '<div class="chips">' + players().map(function (j) {
      var note = (j.banquier ? _t(' <em>· banquier</em>') : '') + (j.quarantaine ? _t(' <em>· quarantaine</em>') : (j.sauter ? _t(' <em>· passe son tour</em>') : ''));
      return '<span class="chip' + (j.id === D.tour ? _t(' now') : '') + (j.actif ? '' : _t(' off')) + '"><i style="background:' + esc(j.hex) + '"></i>' + esc(j.prenom) + (j.moi ? _t(' (moi)') : '') + note + (appli() && j.case ? ' <em>· ' + esc(j.case) + '</em>' : '') + '</span>';
    }).join('') + '</div>';
  }

  /** 1.11.0 : choix des dés au début de la partie (une seule fois). */
  function desChoice() {
    if (D.partie.des) return '';
    if (!D.peut_des) return '<div class="band info">' + svg('dice', '#0B5F67', 18) + '<span>' + esc((player(D.tour) || {}).prenom || '') + _t(' choisit les dés pour toute la partie : dés de l\'appli ou vrais dés.') + '</span></div>';
    return '<section class="card deschoice"><b class="disp">' + _t('Comment lancez-vous les dés ?') + '</b><p class="muted">' + _t('Ce choix vaut pour toute la partie : on ne pourra plus le changer.') + '</p>' +
      '<button class="big y" data-a="desmode" data-m="appli"><span class="ic">' + svg('dice', '#1B1E22', 24) + '</span><span><b>' + _t('Dés de l\'appli') + '</b><span>' + _t('L\'appli lance les dés, sait où est chaque pion et calcule les frais') + '</span></span></button>' +
      '<button class="btn full" data-a="desmode" data-m="physiques">' + _t('Vrais dés, sur la table') + '</button></section>';
  }
  /** 1.11.0 : annuler la dernière action. */
  function undoLine() {
    var u = D.annuler;
    if (!u || !u.peut) return '';
    return '<button class="undo" data-a="undo"><span aria-hidden="true">↶</span><span>' + _t('Annuler : ') + esc(u.label) + '</span></button>';
  }
  function bands() {
    var h = '', m = me();
    if (D.fin_tour) h += '<div class="band dark">' + svg('flag', '#FFE500', 18) + '<span>' + _t('Dernier tour de table : la partie se termine quand chacun a joué le même nombre de tours.') + '</span></div>';
    (D.effets || []).forEach(function (e) {
      if (e.type === 'black_friday') h += '<div class="band dark">' + svg('bag', '#FFE500', 18) + _t('<span>Black Friday chez ') + esc(e.prenom) + _t(' : frais doublés jusqu\'à son prochain tour</span></div>');
      if (e.type === 'flux_tendu' && e.joueur === m.id) h += '<div class="band info">' + svg('bolt', '#0B5F67', 18) + _t('<span>Flux tendu : ta prochaine question n\'aura que 30 secondes</span></div>');
    });
    if (m.quarantaine) {
      var txt = m.q_attente ? _t('Tu es en Zone quarantaine. À ton prochain tour, réponds juste à une question pour sortir.') : (myTurn() ? _t('Tu es en Zone quarantaine : tente ta sortie avec une question.') : _t('Tu es en Zone quarantaine : tu tenteras ta sortie à ton tour.'));
      h += '<div class="band warn">' + svg('lock', '#7A2236', 18) + '<span>' + txt + _t(' (tour ') + Math.min(m.quarantaine, m.q_max) + _t(' sur ') + m.q_max + ')</span></div>';
    }
    if (S.sortieQ && myTurn()) h += '<div class="band go">' + svg('dice', '#12301F', 22) + _t('<span><b>Tu es sorti de quarantaine.</b> Lance les dés, avance ton pion et joue la case où tu arrives.</span></div>');
    if (m.sauter) h += '<div class="band warn">' + svg('skip', '#7A2236', 18) + _t('<span>Tu passes ton prochain tour.</span></div>');
    (me().main || []).filter(function (c) { return c.active; }).forEach(function (c) {
      h += '<div class="band info">' + svg('bolt', '#0B5F67', 18) + '<span>« ' + esc(c.titre) + _t(' » activé pour ta prochaine Carte Question</span></div>');
    });
    return h;
  }

  function viewHome() {
    var m = me(), cur = player(D.tour) || {}, mine = myTurn();
    var inQ = m.quarantaine && !m.q_attente;
    // 1.14.0 : sur tablette et ordinateur, deux colonnes (actions à gauche, mes cartes et titres à droite).
    var h = head() + '<main class="lp-main split"><div class="col-l">';
    h += '<section class="card"><div class="turn"><span class="pion' + (mine ? _t(' me') : '') + '" style="background:' + esc(cur.hex || '#ccc') + '"></span><div><small>' + (mine ? _t('C\'est ton tour') : _t('Tour de jeu')) + '</small><b class="disp">' + (mine ? _t('À toi, ') + esc(m.prenom) + _t(' !') : (/^[aeiouyhàâéèêëîïôöûü]/i.test(cur.prenom || '') ? _t('Au tour d\'') : _t('Au tour de ')) + esc(cur.prenom || '…')) + '</b></div></div>' + chips() + '</section>';
    h += bands();
    h += desChoice();
    if (D.battle && !D.battle.fini) h += '<button class="btn battle full" data-a="btopen">' + _t('Battle en cours : ouvrir la question') + '</button>';
    if (appli()) h += diceBlock(mine, inQ);
    if (D.en_cours) h += _t('<button class="btn teal full" data-a="resume">Reprendre ma question en cours</button>');
    if (D.table_q && !D.table_q.verdict) h += '<button class="btn teal-line full" data-a="tq">' + _t('Question de ') + esc(D.table_q.prenom) + _t(' : t\'entraîner') + '</button>';
    if (inQ) {
      h += '<button class="big k" data-a="qq"' + (mine ? '' : _t(' disabled')) + '><span class="ic">' + svg('lock', '#fff', 24) + _t('</span><span><b>Sortir de quarantaine</b><span>Réponds juste à une question</span></span></button>');
      if (m.peut_payer) h += _t('<button class="btn yellow full" data-a="qpay">J\'ai payé ') + esc(m.prix_sortie) + _t(' $ : je sors</button>');
    } else {
      h += _t('<button class="big q" data-a="question"><span class="ic">?</span><span><b>Carte Question</b><span>Case d\'une entreprise qui a un propriétaire</span></span></button>');
    }
    if (!appli() && !inQ) h += '<button class="big y" data-a="buypick"' + (mine ? '' : _t(' disabled')) + '><span class="ic">' + svg('plus', '#1B1E22', 24) + _t('</span><span><b>Acheter une entreprise</b><span>Entreprise libre : question pour la moitié prix</span></span></button>');
    h += '<button class="big c" data-a="chance"><span class="ic">' + svg('bolt', '#fff', 24) + _t('</span><span><b>Carte Chance</b><span>Case Chance</span></span></button>');
    h += '<button class="big t" data-a="battle"><span class="ic">' + svg('swords', '#fff', 24) + _t('</span><span><b>Battle</b><span>Case Battle : défie un concurrent</span></span></button>');
    if (m.banquier) h += '<button class="big b" data-a="bank"><span class="ic">' + svg('bank', '#1B1E22', 24) + _t('</span><span><b>Banque</b><span>Vendre un titre, hypothèques</span></span></button>');
    else if (!banker()) h += '<div class="band warn">' + svg('bank', '#7A2236', 18) + _t('<span>Aucun banquier sur ce plateau. <button class="linkbtn" data-a="setbank">Désigner le banquier</button></span></div>');
    h += '<div class="row2"><button class="btn" data-a="qenter"' + (m.quarantaine ? _t(' disabled') : '') + _t('>Quarantaine</button><button class="btn dark" data-a="endturn"') + (mine ? '' : _t(' disabled')) + _t('>Fin de mon tour</button></div>');
    h += undoLine();
    if (autoEnd && mine) h += '<p class="autoend" role="status">' + svg('skip', '#0B5F67', 16) + '<span>' + _t('Fin du tour automatique dans ') + '<b data-cd>' + endLeft() + '</b> s</span><button class="linkbtn" data-a="stopend">' + _t('Attendre') + '</button></p>';

    h += '</div><div class="col-r">';
    var codes = m.main || [];
    h += _t('<p class="sec-title">Mes codes à activer · ') + codes.length + '</p>';
    h += codes.length ? '<div class="codes">' + codes.map(function (c) { return '<button class="code' + (c.active ? _t(' active') : '') + '" data-a="code" data-id="' + c.main_id + '">' + esc(c.titre) + '</button>'; }).join('') + '</div>' : _t('<p class="muted" style="margin:0;font-size:13px">Les cartes Chance « à activer » que tu tires restent ici.</p>');

    var tit = m.titres || [];
    h += _t('<p class="sec-title">Mes titres · ') + tit.length + _t(' <button class="linkbtn" data-a="titles">Tout voir</button></p>');
    h += tit.length ? '<div class="list">' + tit.map(function (t) {
      return '<button class="tline" data-a="titles"><span class="bar" style="background:' + esc(t.couleur) + '"></span>' + logoTag(t, 'sm') + '<span class="n">' + esc(t.nom) + '</span><span class="r">' + (t.hypothequee ? _t('Hypothéquée') : esc(t.frais) + ' $' + (t.complet ? ' ×2' : '')) + '</span></button>';
    }).join('') + '</div>' : _t('<p class="muted" style="margin:0;font-size:13px">Quand tu achètes une entreprise, le banquier l\'ajoute ici.</p>');

    if ((D.journal || []).length) {
      h += _t('<p class="sec-title">Sur le plateau</p><div class="journal">') + D.journal.slice(0, 5).map(function (l) { return '<span>• ' + esc(l.texte) + '</span>'; }).join('') + '</div>';
      h += '<button class="linkbtn" data-a="journal" style="align-self:flex-start">' + _t('Tout le journal') + '</button>';
    }
    h += '<button class="btn full" data-a="players">' + _t('Joueurs et titres') + '</button>';
    h += _t('<div style="display:flex;justify-content:space-between;gap:8px"><button class="linkbtn" data-a="order">Ordre de jeu</button><button class="linkbtn" data-a="quit">Quitter le plateau</button></div>');
    if (m.banquier) h += _t('<button class="btn ko-line full" data-a="endgame">Terminer la partie</button><p class="muted" style="margin:-4px 0 0;font-size:12px;text-align:center">Réservé au banquier. Crée le PDF de toutes les questions vues, pour toute la table.</p>');
    return h + '</div></main>';
  }

  /* ------------------------------------------------------------ Question */

  /** 1.11.0 : l'énoncé complet. Un titre du genre « M101 - Mathématiques - Ex4 » passe en petit au-dessus du texte. */
  function isLabel(t) { return /^\s*M\d{3}\b/.test(t || '') && (t || '').length < 70; }
  function qStatement(q) {
    var lbl = q.contenu && isLabel(q.texte);
    return (lbl ? '<p class="qlabel">' + esc(q.texte) + '</p>' : '<p class="qtext">' + esc(q.texte || '') + '</p>') +
      (q.contenu ? '<div class="qcontent' + (lbl ? ' main' : '') + '">' + q.contenu + '</div>' : '') +
      (q.image ? '<img class="qimg" src="' + esc(q.image) + '" alt="">' : '');
  }
  function remaining() {
    if (!Q || !Q.d) return 0;
    var el = Math.floor((Date.now() - Q.at) / 1000) + (Q.d.maintenant - Q.d.debut);
    return Math.max(0, Q.d.chrono - el);
  }
  function ringHtml() {
    var r = remaining(), tot = Math.max(1, Q.d.chrono), c = 2 * Math.PI * 44, f = c * r / tot;
    return '<div class="ring' + (r === 0 ? _t(' over') : '') + '" id="ring"><svg viewBox="0 0 100 100" width="84" height="84" aria-hidden="true"><circle cx="50" cy="50" r="44" fill="none" stroke="rgba(255,255,255,.2)" stroke-width="9"/><circle class="fg" cx="50" cy="50" r="44" fill="none" stroke="#FFE500" stroke-width="9" stroke-linecap="round" stroke-dasharray="' + f.toFixed(1) + ' ' + c.toFixed(1) + '" transform="rotate(-90 50 50)"/></svg><div class="v"><b>' + r + '</b><span>' + (r ? _t('sur ') + tot + ' s' : _t('temps écoulé')) + '</span></div></div>';
  }
  function startTick() {
    clearInterval(tick);
    tick = setInterval(function () {
      var ow = document.querySelector('[data-ow]');
      if (ow && Q) { var ol = offreLeft(); ow.textContent = ol; if (!ol) render('question', { top: false }); return; }
      var el = document.getElementById('ring'); if (!el || !Q) { if (!document.querySelector('.waitown')) clearInterval(tick); return; }
      var r = remaining(); el.outerHTML = ringHtml();
      if (r === 0) {
        clearInterval(tick); try { navigator.vibrate && navigator.vibrate([200, 100, 200]); } catch (e) {}
        if (Q.d && Q.d.question && Q.d.question.cliquable && !Q.result) choose([]);
      }
    }, 1000);
  }

  function ctxTitle() {
    var ctx = Q.d.contexte;
    if (ctx === 'quarantaine') return _t('Sortie de quarantaine');
    if (Q.seq) return Q.seq.card.titre;
    if (ctx === 'seconde') return _t('Seconde chance');
    if (ctx === 'achat') return _t('Achat · ') + ((Q.d.meta || {}).titre_nom || '');
    return _t('Carte Question');
  }

  function choicesHtml(q) {
    var list = q.choix || [];
    if (!list.length) return '';
    if (!q.cliquable) return '<div class="list">' + list.map(function (c) { return '<div class="choice"><i>' + esc(c.lettre) + '</i><span>' + esc(c.texte) + '</span></div>'; }).join('') + '</div>';
    var res = Q.result, multi = (q.nb_bonnes || 1) > 1, sel = Q.sel || [];
    var h = multi && !res ? _t('<p class="pick-hint">Plusieurs réponses sont justes : touche-les toutes, puis Valider.</p>') : '';
    h += '<div class="list" role="group" aria-label="Propositions de réponse">' + list.map(function (c) {
      var cls = _t('choice pick');
      if (res && res.verdict === 'juste' && (res.bonnes || []).indexOf(c.lettre) < 0) return ''; // 1.15.0 : juste, seulement la bonne réponse
      if (res) {
        var good = (res.bonnes || []).indexOf(c.lettre) >= 0, mine = (res.choisis || []).indexOf(c.lettre) >= 0;
        cls += good ? _t(' good') : (mine ? _t(' bad') : _t(' dim'));
        if (mine) cls += _t(' mine');
      } else if (sel.indexOf(c.lettre) >= 0) cls += _t(' sel');
      var mark = res ? ((res.bonnes || []).indexOf(c.lettre) >= 0 ? _t('<b class="mk">Juste</b>') : ((res.choisis || []).indexOf(c.lettre) >= 0 ? _t('<b class="mk">Ton choix</b>') : '')) : '';
      return '<button type="button" class="' + cls + '" data-a="pick" data-l="' + esc(c.lettre) + '"' + (res ? _t(' disabled') : '') + (multi && !res ? ' aria-pressed="' + (sel.indexOf(c.lettre) >= 0) + '"' : '') + '><i>' + esc(c.lettre) + '</i><span>' + esc(c.texte) + '</span>' + mark + '</button>';
    }).join('') + '</div>';
    if (multi && !res) h += '<button class="btn dark full" data-a="pickok"' + (sel.length ? '' : _t(' disabled')) + _t('>Valider ma réponse</button>');
    if (!res) h += calcHtml(q);
    return h;
  }

  /** Combien de secondes le propriétaire a encore pour prendre la question (0 : c'est fini). */
  function offreLeft() {
    var d = Q.d; if (!d || !(d.meta || {}).proprio_offre || Q.taken) return 0;
    return Math.max(0, Math.ceil(d.debut - d.maintenant - (Date.now() - Q.at) / 1000));
  }
  function viewWaitOwner() {
    var meta = Q.d.meta || {}, t = Q.taken, h = '<div class="qscreen"><div class="qtop"><button class="icon-btn light" data-a="qback" aria-label="Retour au plateau">' + svg('back', '#fff', 20) + '</button><span class="t">' + _t('Carte Question') + '</span><span class="qsp" aria-hidden="true"></span></div><div class="sheet">';
    if (!t) {
      h += '<div class="waitown"><b data-ow>' + offreLeft() + '</b><p>' + esc(meta.owner_nom || '') + _t(' (propriétaire) peut répondre à ta place. Sinon, la question s\'affiche ici.') + '</p></div>';
    } else if (!t.verdict) {
      h += '<div class="waitown"><b>…</b><p>' + esc(t.prenom) + _t(' répond à ta place sur son téléphone.') + '</p></div>';
    } else {
      h += '<div class="result ' + (t.verdict === 'juste' ? 'ko' : 'ok') + '" role="status">' + esc(t.message) + '</div><p class="muted" style="margin:0;font-size:13px">' + _t('Le banquier fait les paiements.') + '</p><div class="spacer"></div><button class="btn dark full" data-a="qdone">' + _t('Retour au plateau') + '</button>';
    }
    return h + '</div></div>';
  }

  function viewQuestion() {
    if (Q.taken || offreLeft() > 0) return viewWaitOwner();
    var d = Q.d, q = d.question, meta = d.meta || {}, m = me();
    var cls = d.contexte === 'quarantaine' ? _t(' quar') : (Q.seq ? _t(' chance') : '');
    var who = meta.label || (Q.seq && Q.seq.total > 1 ? _t('Question ') + (Q.seq.i + 1) + _t(' sur ') + Q.seq.total : m.prenom + _t(' répond'));
    var pills = '';
    if (meta.promo) pills += _t('<span class="pill">Code promo activé</span>');
    if (meta.heures_sup) pills += _t('<span class="pill">Heures sup. : chrono doublé</span>');
    if (meta.flux_tendu) pills += _t('<span class="pill">Flux tendu : 30 s</span>');
    if (meta.proprietaire || Q.owner) pills += _t('<span class="pill">Le propriétaire répond</span>');
    var h = '<div class="qscreen' + cls + '"><div class="qtop"><button class="icon-btn light" data-a="qback" aria-label="Retour au plateau">' + svg('back', '#fff', 20) + '</button><span class="t">' + esc(ctxTitle()) + '</span><span class="qsp" aria-hidden="true"></span></div>';
    var sub = q.theme && q.theme !== q.module_titre ? q.module_titre : '';
    h += '<div class="qinfo">' + ringHtml() + '<div class="who"><b>' + esc(who) + '</b>' + (sub ? '<span>' + esc(sub) + '</span>' : '') + pills + '</div></div>';
    h += '<div class="sheet">' + qBody(q);
    return h + qEnd(d, q);
  }

  function qBody(q) {
    var h = '<div class="qhead"><div class="qcode"><small>' + esc(q.module || _t('Module')) + '</small><b>' + esc(q.repere || q.module || '—') + _t('</b></div><div class="qtheme"><small>Thème</small><b>') + esc(q.theme || q.module_titre || '') + '</b></div></div>';
    h += '<section class="qbox"><div class="lbl"><span class="dot">' + svg('q', '#fff', 20) + _t('</span>Question</div>') + qStatement(q) +
      choicesHtml(q) + '</section>';
    return h;
  }

  function answerBox() {
    if (!Q.answer) return '';
    var rep = (Q.answer.reponse || []).length ? Q.answer.reponse.map(esc).join('<br>') : _t('Pas de réponse enregistrée : voir la question dans LogiQ.');
    return '<section class="abox"><div class="lbl"><span class="dot">' + svg('bulb', '#fff', 20) + _t('</span>Réponse</div><p class="atext">') + rep + '</p>' + (Q.answer.explication ? '<p class="expl">' + esc(Q.answer.explication) + '</p>' : '') + '</section>';
  }

  function qEnd(d, q) {
    var h = '', meta = d.meta || {};
    if (Q.result && q.cliquable && Q.result.explication) {
      h += '<section class="abox"><div class="lbl"><span class="dot">' + svg('bulb', '#fff', 20) + _t('</span>Explication</div><p class="expl" style="margin:0">') + esc(Q.result.explication) + '</p></section>';
    }
    h += answerBox();
    if (Q.result) {
      h += '<div class="result ' + (Q.result.verdict === 'juste' ? 'ok' : 'ko') + '" role="status">' + esc(Q.result.message) + '</div>';
      if (Q.result.verdict === 'faux' && !Q.seq && d.contexte !== 'quarantaine' && d.contexte !== 'achat' && hand('code_seconde_chance').length) {
        h += '<button class="btn yellow full" data-a="usecode" data-id="' + hand('code_seconde_chance')[0].main_id + _t('">Activer « ') + esc(hand('code_seconde_chance')[0].titre) + ' »</button>';
      }
      var libre = d.contexte === 'quarantaine' && Q.result.verdict === 'juste' && Q.result.libre;
      if (libre) {
        h += '<div class="dicebox">' + svg('dice', '#12301F', 40) + _t('<div><b>Lance les dés !</b><span>Tu sors de quarantaine : lance les dés, avance ton pion et joue la case où tu arrives. Ton tour continue.</span></div></div>');
      }
      if (Q.result.tour_suivant) {
        h += '<div class="band info">' + svg('skip', '#0B5F67', 18) + '<span>' + _t('Ton tour est terminé. Au tour de ') + '<b>' + esc(Q.result.tour_suivant.prenom) + '</b>.</span></div>';
      }
      h += '<div class="spacer"></div>';
      if (Q.seq && Q.seq.i + 1 < Q.seq.total) h += _t('<button class="btn dark full" data-a="seqnext">Question suivante</button>');
      else if (libre) h += '<button class="btn ok full" data-a="qdone">' + svg('dice', '#fff', 20) + _t(' J\'ai compris : je lance les dés</button>');
      else if (Q.result.tour_suivant) {
        h += '<button class="btn dark full" data-a="qdone">' + _t('OK, au joueur suivant') + '</button>';
        h += _t('<button class="linkbtn" data-a="rejoue" style="align-self:center">J\'ai fait un double 6 : je rejoue</button>');
      }
      else h += '<button class="btn dark full" data-a="qdone">' + (Q.seq ? _t('Voir le résultat de la carte') : _t('Retour au plateau')) + '</button>';
    } else if (Q.answer) {
      h += _t('<div class="row2"><button class="btn ok" data-a="verdict" data-v="juste">Juste</button><button class="btn ko" data-a="verdict" data-v="faux">Faux</button></div>');
    } else {
      if (!q.cliquable) h += '<button class="btn teal full" data-a="reveal" style="font-weight:700">' + svg('bulb', '#0B5F67', 18) + _t(' Voir la réponse</button>');
      h += '<div class="spacer"></div>';
      if (d.contexte === 'normal' && !meta.proprietaire && !Q.owner && !appli()) h += _t('<button class="btn ghost full" data-a="owner">Le propriétaire répond à ma place</button>');
      if (d.contexte !== 'achat' && hand('code_autre_question').length) h += '<button class="btn yellow full" data-a="usecode" data-id="' + hand('code_autre_question')[0].main_id + _t('">Changer de question (« ') + esc(hand('code_autre_question')[0].titre) + ' »)</button>';
    }
    return h + '</div></div>';
  }

  /* ------------------------------------------------------------ Dés dans l'appli */

  function appli() { return !!(D && D.partie && D.partie.des === 'appli'); }
  function face(n) {
    var on = { 1: [4], 2: [0, 8], 3: [0, 4, 8], 4: [0, 2, 6, 8], 5: [0, 2, 4, 6, 8], 6: [0, 2, 3, 5, 6, 8] }[n] || [];
    var h = '<span class="die">'; for (var i = 0; i < 9; i++) h += '<i' + (on.indexOf(i) >= 0 ? ' class="on"' : '') + '></i>'; return h + '</span>';
  }
  function caseName(i) { var c = (D.cases || [])[i]; return c ? c.nom : ''; }
  var PASSIF = ['rien', 'payer', 'taxe', 'stockage', 'express', 'quarantaine'];

  function diceBlock(mine, inQ) {
    var L = D.lancer, m = me(), h = '';
    if (mine && !inQ && !m.quarantaine) {
      if (L && L.choisir) {
        h += '<div class="card dicecard"><b>' + _t('Livraison sur mesure : choisis ta case d\'arrivée') + '</b><select id="pickc">' + (D.cases || []).filter(function (c) { return c.i !== 10; }).map(function (c) { return '<option value="' + c.i + '">' + esc(c.nom) + '</option>'; }).join('') + '</select><button class="btn dark full" data-a="pickcase">' + _t('Aller sur cette case') + '</button></div>';
      } else if (!L || L.rejouer) {
        h += '<button class="big y" data-a="roll"><span class="ic">' + svg('dice', '#1B1E22', 26) + '</span><span><b>' + _t('Lancer les dés') + '</b><span>' + (L && L.rejouer ? _t('Tu rejoues : relance les dés !') : _t('Puis avance ton pion de ce nombre de cases')) + '</span></span></button>';
      }
    }
    if (L && L.case) {
      var who = player(L.j) || {}, c = L.case, sum = L.des[0] + L.des[1], moi = L.j === m.id;
      var txt = moi ? c.msg : (esc(who.prenom || '') + _t(' est sur ') + '<b>' + esc(c.nom) + '</b>.' + (c.owner && c.owner.id === m.id && c.action === 'question' ? ' ' + _t('C\'est ton entreprise : tu pourras répondre à sa place.') : ''));
      h += '<div class="card dicecard"><div class="dres">' + face(L.des[0]) + face(L.des[1]) + '<div><small>' + (moi ? _t('Tu fais') : esc(who.prenom || '') + _t(' fait')) + ' ' + sum + '</small><b>' + esc(c.nom) + '</b>' + (L.go ? '<em>' + _t('Passage par GO : +200 $ (banquier)') + '</em>' : '') + '</div></div><p>' + (moi ? esc(txt) : txt) + '</p>';
      if (moi && c.action === 'question' && c.owner && c.owner.id !== m.id) h += chezHtml(c);
      if (moi && mine) {
        if (c.action === 'question' && !D.en_cours) h += '<button class="btn teal full" data-a="question">' + _t('Carte Question') + '</button>';
        if (c.action === 'chance') h += '<button class="btn chance full" data-a="chance">' + _t('Carte Chance') + '</button>';
        if (c.action === 'battle') h += '<button class="btn battle full" data-a="battle">Battle · ' + c.mise + ' $</button>';
        if (c.action === 'acheter' && titreLibre(c.titre) && !D.en_cours) h += buyBox(c.titre, c.nom, c.prix); // 1.15.0 : un service aussi
      }
      if (m.banquier && c.action === 'acheter' && titreLibre(c.titre)) {
        h += '<div class="row2"><button class="btn" data-a="auction" data-id="' + c.titre + '">' + _t('Enchères') + '</button></div>';
      }
      h += '</div>';
    }
    return h;
  }
  /** 1.15.0 (alpEDIA 0.11.2) · Le visiteur sait chez qui il est arrivé et ce qu'il risque. */
  function chezHtml(c) {
    var o = player(c.owner.id) || c.owner, half = Math.round((c.frais || 0) / 2);
    return '<div class="chez"><span class="pion" style="background:' + esc(o.hex || '#888') + '"></span><div><small>' + esc(c.nom) + '</small><b class="disp">' + _t('Tu es chez ') + esc(o.prenom) + ' !</b></div></div>' +
      '<ul class="pstakes"><li class="ok">' + _t('Juste : tu ne paies rien.') + '</li><li class="ko">' + _t('Faux : tu paies ') + '<b>' + (c.frais || 0) + ' $</b> ' + _t('à ') + esc(o.prenom) + '.</li></ul>' +
      '<p class="muted" style="margin:0 0 8px;font-size:13px">' + esc(o.prenom) + _t(' peut répondre à ta place : juste, tu lui paies les frais ; faux, il te verse ') + half + ' $.</p>';
  }
  // 1.13.0 : entreprise libre : question avant l'achat (juste = moitié prix, faux = prix plein). 1.15.0 : service aussi.
  function buyBox(id, nom, prix) {
    return '<div class="buybox"><ul><li>' + _t('juste : moitié prix, ') + '<b>' + Math.floor(prix / 2) + ' $</b></li><li>' + _t('faux : prix plein, ') + '<b>' + prix + ' $</b></li></ul>' +
      '<button class="btn teal full" data-a="buyq" data-id="' + id + '">' + _t('J\'achète : Carte Question') + '</button><button class="btn full" data-a="nobuy" data-n="' + esc(nom) + '">' + _t('Je n\'achète pas : enchères') + '</button></div>';
  }
  function titreLibre(id) { return (D.catalogue || []).some(function (t) { return t.id === id && t.libre; }); }

  var rolling = false, rollEl = null;
  function rollDice() {
    if (busy || rolling) return; busy = true; rolling = true; stopEnd();
    if (!rollEl) { rollEl = document.createElement('div'); rollEl.className = 'rollfx'; document.body.appendChild(rollEl); }
    rollEl.hidden = false; rollEl.className = 'rollfx shaking';
    var t0 = Date.now(), res = null, err = null;
    var spin = setInterval(function () { rollEl.innerHTML = '<div class="dice">' + face(1 + Math.floor(Math.random() * 6)) + face(1 + Math.floor(Math.random() * 6)) + '</div><span>' + _t('Les dés roulent…') + '</span>'; }, 110);
    function done() {
      if ((!res && !err) || Date.now() - t0 < 1300) return;
      clearInterval(spin); clearInterval(wait); busy = false; rolling = false;
      if (err) { rollEl.hidden = true; fail(err); return; }
      var L = res.lancer, sum = L.des[0] + L.des[1];
      rollEl.className = 'rollfx';
      rollEl.innerHTML = '<div class="dice land">' + face(L.des[0]) + face(L.des[1]) + '</div><span>' + _t('Tu fais') + ' <b>' + sum + '</b>' + (L.rejouer ? ' · ' + _t('double 6 !') : '') + '</span><small>' + _t('Avance ton pion jusqu\'à ') + esc(L.case.nom) + '</small>';
      try { navigator.vibrate && navigator.vibrate(60); } catch (e) {}
      setTimeout(function () { rollEl.hidden = true; }, 2600);
      D.lancer = L; render('home', { top: false });
      if (!L.rejouer && PASSIF.indexOf(L.case.action) >= 0) armEnd();
      refresh(true);
    }
    var wait = setInterval(done, 100);
    api('des', { op: 'lancer' }).then(function (r) { res = r; }).catch(function (e) { err = e; });
  }

  function undoSheet() {
    var u = D.annuler; if (!u) return;
    var m = modal('<h2>' + _t('Annuler la dernière action ?') + '</h2><p><b>' + esc(u.label) + '</b>' + (u.par ? ' · ' + esc(u.par) : '') + '</p><p class="muted">' + _t('L\'appli revient à l\'état d\'avant cette action.') + (appli() ? '' : ' ' + _t('Si des billets ont été échangés, rendez-les.')) + '</p><button class="btn dark full" data-x="ok">' + _t('Oui, annuler') + '</button><button class="btn full" data-close>' + _t('Non') + '</button>');
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      if (e.target.closest('[data-x="ok"]')) { closeModal(); stopEnd(); Q = null; act('annuler', { id: u.id }, null, function () { go('home'); }); }
    });
  }

  /* ------------------------------------------------------------ Le propriétaire répond sur son téléphone */

  var offreSeen = 0, offreOff = 0;
  function ownerOffer(o) {
    offreOff = o.maintenant - Date.now() / 1000;
    var left = function () { return Math.max(0, Math.ceil(o.fin - (Date.now() / 1000 + offreOff))); };
    var m = modal('<h2>' + esc(o.prenom) + _t(' est sur ') + esc(o.titre) + '</h2><p>' + _t('C\'est ton entreprise. Réponds à sa place :') + '</p><ul class="pstakes"><li class="ok">' + _t('Juste : il te verse ') + '<b>' + o.frais + ' $</b>.</li><li class="ko">' + _t('Faux : tu lui verses ') + '<b>' + Math.round(o.frais / 2) + ' $</b> ' + _t('(la moitié).') + '</li></ul><p class="muted" style="margin:0;font-size:13px">' + _t('Sinon, c\'est lui qui répond : s\'il se trompe, il te paie les frais.') + '</p><p class="offcd"><b data-ocd>' + left() + '</b> s</p><button class="btn teal full" data-x="take">' + _t('Je réponds à sa place') + '</button><button class="btn full" data-x="pass">' + _t('Laisser ') + esc(o.prenom) + _t(' répondre') + '</button>');
    try { navigator.vibrate && navigator.vibrate([150, 80, 150]); } catch (e) {}
    var t = setInterval(function () { var el = m.querySelector('[data-ocd]'); if (!el || !document.body.contains(m)) { clearInterval(t); return; } el.textContent = left(); if (!left()) { clearInterval(t); closeModal(); } }, 250);
    m.addEventListener('click', function (e) {
      var x = e.target.closest('[data-x]'); if (!x) return;
      clearInterval(t); closeModal();
      api('proprio', { op: x.getAttribute('data-x') === 'take' ? 'prendre' : 'passer', tirage: o.tirage }).then(function (r) {
        if (r && r.tirage) { stopEnd(); Q = { d: r, at: Date.now() }; render('question'); }
      }).catch(fail);
    });
  }

  /* ---------- 1.15.0 (alpEDIA 0.11.2) · Le propriétaire est prévenu dès qu'un concurrent arrive chez lui ---------- */
  var arriveSeen = '';
  function ownerArrive(d) {
    var L = d.lancer, c = L && L.case, m = d.moi || {};
    if (!c || !c.owner || c.owner.id !== m.id || L.j === m.id || c.action !== 'question') return;
    var k = JSON.stringify([L.j, L.des, c.i]);
    if (arriveSeen === k) return;
    arriveSeen = k;
    var who = player(L.j) || {};
    toast((who.prenom || '') + _t(' arrive chez toi (') + c.nom + _t(') ! Tiens-toi prêt à répondre à sa place.'));
    try { navigator.vibrate && navigator.vibrate([60, 60, 60]); } catch (e) {}
  }

  /* ---------- 1.15.0 (alpEDIA 0.11.3) · Calculatrice sur les questions avec des nombres ---------- */
  function hasNumbers(q) { return /\d/.test([q.texte, String(q.contenu || '').replace(/<[^>]+>/g, ' ')].concat((q.choix || []).map(function (c) { return c.texte; })).join(' ')); }
  function calcHtml(q) {
    if (!q || !hasNumbers(q)) return '';
    var keys = ['C', '(', ')', '÷', '7', '8', '9', '×', '4', '5', '6', '−', '1', '2', '3', '+', '0', '.', '⌫', '='];
    return '<div class="calcw"><button type="button" class="btn calcbtn" data-calc-open="1" aria-expanded="false">' + _t('Calculatrice') + '</button>' +
      '<div class="calc" hidden><output class="calc-d" aria-live="polite">0</output><div class="calc-k">' +
      keys.map(function (k) { return '<button type="button" data-calc="' + k + '" class="' + ('÷×−+='.indexOf(k) >= 0 ? 'op' : (k === 'C' || k === '⌫' ? 'fn' : '')) + '"' + (k === '⌫' ? ' aria-label="' + _t('Effacer') + '"' : '') + '>' + k + '</button>'; }).join('') + '</div></div></div>';
  }
  /** Calcul sans eval : nombres, + − × ÷, parenthèses, moins devant un nombre. */
  function calcEval(str) {
    var t = String(str).replace(/×/g, '*').replace(/÷/g, '/').replace(/−/g, '-').replace(/'/g, '').replace(/,/g, '.'), i = 0;
    function sp() { while (t[i] === ' ') i++; }
    function num() { sp(); var m = /^\d*\.?\d+(e[+-]?\d+)?/i.exec(t.slice(i)) || /^\d+\.?/.exec(t.slice(i)); if (!m) throw 0; i += m[0].length; return parseFloat(m[0]); }
    function fac() { sp(); if (t[i] === '-') { i++; return -fac(); } if (t[i] === '+') { i++; return fac(); } if (t[i] === '(') { i++; var v = add(); sp(); if (t[i] === ')') i++; return v; } return num(); }
    function mul() { var v = fac(); for (;;) { sp(); if (t[i] === '*') { i++; v *= fac(); } else if (t[i] === '/') { i++; v /= fac(); } else return v; } }
    function add() { var v = mul(); for (;;) { sp(); if (t[i] === '+') { i++; v += mul(); } else if (t[i] === '-') { i++; v -= mul(); } else return v; } }
    var v = add(); sp(); if (i < t.length || !isFinite(v)) throw 0;
    return v;
  }
  function calcFmt(v) { var r = Math.round(v * 1e6) / 1e6, sgn = r < 0 ? '-' : '', a = Math.abs(r).toString().split('.'); return sgn + a[0].replace(/\B(?=(\d{3})+(?!\d))/g, '’') + (a[1] ? '.' + a[1] : ''); }
  function calcKey(btn) {
    var box = btn.closest('.calc'), d = box.querySelector('.calc-d'), k = btn.getAttribute('data-calc'), cur = box.getAttribute('data-x') || '';
    if (box.getAttribute('data-done') && /[0-9.(]/.test(k)) cur = '';
    box.removeAttribute('data-done');
    if (k === 'C') cur = '';
    else if (k === '⌫') cur = cur.slice(0, -1);
    else if (k === '=') {
      try { var v = calcEval(cur); cur = String(Math.round(v * 1e6) / 1e6); box.setAttribute('data-x', cur); box.setAttribute('data-done', '1'); d.textContent = calcFmt(v); return; }
      catch (e) { d.textContent = _t('Erreur'); box.setAttribute('data-x', ''); return; }
    } else cur += k;
    box.setAttribute('data-x', cur);
    d.textContent = cur ? cur.replace(/(\d)(?=(\d{3})+(?!\d))/g, '$1’') : '0';
  }
  document.addEventListener('click', function (e) {
    var o = e.target.closest('[data-calc-open]');
    if (o) { var cw = o.parentNode.querySelector('.calc'); cw.hidden = !cw.hidden; o.setAttribute('aria-expanded', cw.hidden ? 'false' : 'true'); return; }
    var k = e.target.closest('[data-calc]'); if (k) calcKey(k);
  });

  /* ---------- 1.15.0 (alpEDIA 0.11.1, 0.11.6) · La question d'un autre joueur sur tous les téléphones, entraînement ---------- */
  var tqSeen = {}, tqPick = {};
  function practKey() { return 'lp_entr_' + (S.code || '') + '_' + (S.jeton || '').slice(0, 8); }
  function pract() { try { return JSON.parse(localStorage.getItem(practKey()) || 'null') || { ok: 0, n: 0, vu: {} }; } catch (e) { return { ok: 0, n: 0, vu: {} }; } }
  function tqFree() { return (screen === 'home' || screen === 'titles' || screen === 'players' || screen === 'bank') && !document.querySelector('.modal'); }
  function tableQ(d) {
    var t = d.table_q;
    if (!t) return;
    var open = document.querySelector('.modal [data-tqs]');
    if (!t.verdict) {
      if (!tqSeen[t.tirage] && tqFree()) { tqSeen[t.tirage] = 'q'; spectSheet(t); }
      return;
    }
    if (open && +open.getAttribute('data-tqs') === t.tirage && open.getAttribute('data-k') === 'q') closeModal();
    var st = tqSeen[t.tirage];
    if (st === 'c' || st === 'l' || !tqFree()) return;
    if (tqPick[t.tirage] && tqPick[t.tirage].done) { tqSeen[t.tirage] = 'c'; tqCorr(t); }
    else { tqSeen[t.tirage] = 'l'; tqLate(t); }
  }
  function tqChoices(q, pick, attr, done) {
    return '<div class="list" role="group">' + (q.choix || []).map(function (c) {
      var on = pick && pick.l.indexOf(c.lettre) >= 0;
      return '<button type="button" class="choice pick' + (on ? ' sel' : '') + '" ' + attr + '="' + esc(c.lettre) + '"' + (done ? ' disabled' : '') + '><i>' + esc(c.lettre) + '</i><span>' + esc(c.texte) + '</span></button>';
    }).join('') + '</div>';
  }
  function spectSheet(t) {
    var q = t.question, pick = tqPick[t.tirage], done = pick && pick.done, multi = (q.nb_bonnes || 1) > 1;
    var mine = t.visiteur === me().id;
    var h = '<div data-tqs="' + t.tirage + '" data-k="q"><p class="sec-title" style="margin:0">' + esc(t.prenom) + _t(' répond') + '</p>' +
      (mine ? '<div class="band warn"><span>' + esc(t.prenom) + _t(' répond à ta place ! Juste : tu lui paies les frais. Faux : il te verse la moitié des frais.') + '</span></div>' : '') +
      '<div class="band info"><span>' + _t('Toi aussi, réponds pour t\'entraîner : ça ne compte pas dans la partie. La correction arrive quand il a répondu.') + '</span></div>' +
      qStatement(q) + tqChoices(q, pick, 'data-tqc', done);
    if (multi && !done) h += '<p class="pick-hint">' + _t('Plusieurs réponses sont justes : touche-les toutes, puis Valider.') + '</p><button class="btn dark full" data-tqv="1">' + _t('Valider ma réponse') + '</button>';
    if (done) h += '<div class="band info"><span>' + _t('Ta réponse est notée. Attends la correction.') + '</span></div>';
    h += calcHtml(q);
    var sc = pract();
    if (sc.n) h += '<p class="muted" style="margin:6px 0 0;font-size:13px">' + _t('Ton entraînement dans cette partie : ') + sc.ok + _t(' sur ') + sc.n + '</p>';
    var m = modal(h + '</div><button class="btn full" data-close>' + _t('Fermer') + '</button>');
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var b = e.target.closest('[data-tqc]'), v = e.target.closest('[data-tqv]');
      var p = tqPick[t.tirage] = tqPick[t.tirage] || { l: [], done: false };
      if (b && !p.done) {
        var l = b.getAttribute('data-tqc');
        if (multi) { var i = p.l.indexOf(l); if (i >= 0) p.l.splice(i, 1); else p.l.push(l); b.classList.toggle('sel'); return; }
        p.l = [l]; p.done = true; spectSheet(t); return;
      }
      if (v && !p.done) { if (!p.l.length) { toast(_t('Touche au moins une proposition.')); return; } p.done = true; spectSheet(t); }
    });
  }
  /** Le joueur a répondu, toi pas encore : il a juste ou faux, et toi ? La correction après ton choix. */
  function tqLate(t) {
    var q = t.question, multi = (t.bonnes || []).length > 1, pick = { l: [], done: false };
    var h = '<div data-tqs="' + t.tirage + '" data-k="l"><p class="sec-title" style="margin:0">' + _t('À toi de t\'entraîner') + '</p>' +
      '<div class="result ' + (t.verdict === 'juste' ? 'ok' : 'ko') + '">' + esc(t.prenom) + (t.verdict === 'juste' ? _t(' a répondu juste.') : _t(' s\'est trompé.')) + ' ' + _t('Et toi ? Choisis ta réponse, puis tu verras la correction. Ça ne compte pas dans la partie.') + '</div>' +
      qStatement(q) + tqChoices(q, pick, 'data-tql', false);
    if (multi) h += '<p class="pick-hint">' + _t('Plusieurs réponses sont justes : touche-les toutes, puis Valider.') + '</p><button class="btn dark full" data-tqlv="1">' + _t('Valider ma réponse') + '</button>';
    h += calcHtml(q) + '</div><button class="btn full" data-tqskip="1">' + _t('Voir la correction sans répondre') + '</button>';
    var m = modal(h);
    m.addEventListener('click', function (e) {
      var b = e.target.closest('[data-tql]');
      if (b) {
        var l = b.getAttribute('data-tql');
        if (multi) { var i = pick.l.indexOf(l); if (i >= 0) pick.l.splice(i, 1); else pick.l.push(l); b.classList.toggle('sel'); return; }
        pick.l = [l]; pick.done = true;
      } else if (e.target.closest('[data-tqlv]')) { if (!pick.l.length) { toast(_t('Touche au moins une proposition.')); return; } pick.done = true; }
      else if (!e.target.closest('[data-tqskip]')) return;
      if (pick.done) tqPick[t.tirage] = pick;
      tqSeen[t.tirage] = 'c'; tqCorr(t);
    });
  }
  /** Correction pour les autres joueurs : la bonne en vert ; la réponse fausse du joueur (et la tienne) en rouge. */
  function tqCorr(t) {
    var q = t.question, good = t.bonnes || [], his = t.choisis || [], pk = tqPick[t.tirage], mine = pk && pk.done ? pk.l : [];
    var h = '<div class="result ' + (t.verdict === 'juste' ? 'ok' : 'ko') + '"><b>' + esc(t.prenom) + (t.verdict === 'juste' ? _t(' : juste !') : _t(' : faux')) + '</b></div>' + qStatement(q);
    h += '<div class="list">' + (q.choix || []).map(function (c) {
      var ok = good.indexOf(c.lettre) >= 0, bad = !ok && (his.indexOf(c.lettre) >= 0 || mine.indexOf(c.lettre) >= 0), tags = [];
      if (his.indexOf(c.lettre) >= 0) tags.push(_t('Réponse de ') + t.prenom);
      if (mine.indexOf(c.lettre) >= 0) tags.push(_t('Ta réponse'));
      return '<button type="button" disabled class="choice pick' + (ok ? ' good' : (bad ? ' bad' : ' dim')) + (tags.length ? ' mine' : '') + '"><i>' + esc(c.lettre) + '</i><span>' + esc(c.texte) + (tags.length ? '<small class="tarep">' + esc(tags.join(' · ')) + '</small>' : '') + '</span>' + (ok ? '<b class="mk">✓</b>' : (bad ? '<b class="mk">✗</b>' : '')) + '</button>';
    }).join('') + '</div>';
    if (mine.length) {
      var okMe = mine.length === good.length && mine.every(function (l) { return good.indexOf(l) >= 0; }), sc = pract();
      if (!sc.vu[t.tirage]) { sc.vu[t.tirage] = 1; sc.n++; if (okMe) sc.ok++; try { localStorage.setItem(practKey(), JSON.stringify(sc)); } catch (e) {} }
      h += '<div class="result ' + (okMe ? 'ok' : 'ko') + '"><b>' + (okMe ? _t('Toi : juste !') : _t('Toi : faux.')) + '</b> ' + _t('Ton entraînement dans cette partie : ') + sc.ok + _t(' sur ') + sc.n + '</div>';
    }
    if (t.explication) h += '<p class="expl">' + esc(t.explication) + '</p>';
    var m = modal('<div data-tqs="' + t.tirage + '" data-k="c">' + h + '</div><button class="btn dark full" data-close>OK</button>');
    m.addEventListener('click', function (e) { if (e.target.closest('[data-close]')) closeModal(); });
  }

  /* ---------- 1.15.0 (alpEDIA 0.11.4) · Tout le journal du plateau, avec l'heure ---------- */
  var JR = [];
  function hhmm(ts) { var d = new Date(ts * 1000); return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); }
  function journalSheet(avant) {
    api('journal', { avant: avant || 0 }).then(function (r) {
      JR = avant ? JR.concat(r.lignes) : r.lignes;
      var off = (r.maintenant || 0) - Date.now() / 1000;
      var m = modal('<h2>' + _t('Journal du plateau') + '</h2><ul class="logl">' + JR.map(function (l) { return '<li><time>' + hhmm(l.t - off) + '</time>' + esc(l.texte) + '</li>'; }).join('') + '</ul>' +
        (r.plus && JR.length ? '<button class="btn full" data-jplus="' + JR[JR.length - 1].id + '">' + _t('Lignes plus anciennes') + '</button>' : '') + '<button class="btn dark full" data-close>' + _t('Fermer') + '</button>');
      m.addEventListener('click', function (e) {
        if (e.target.closest('[data-close]')) { closeModal(); return; }
        var p = e.target.closest('[data-jplus]'); if (p) journalSheet(+p.getAttribute('data-jplus'));
      });
    }).catch(fail);
  }

  /* ------------------------------------------------------------ Battle sur les deux téléphones */

  var BT = null, btPick = [], btOff = 0, btT = null, btDone = {};
  function btNow() { return Date.now() / 1000 + btOff; }
  function openBattle(b) {
    BT = b; btOff = b.maintenant - Date.now() / 1000; btPick = [];
    try { navigator.vibrate && navigator.vibrate([120, 80, 120]); } catch (e) {}
    go('battle'); btTick();
  }
  function btTick() {
    clearInterval(btT);
    btT = setInterval(function () {
      if (screen !== 'battle' || !BT) { clearInterval(btT); return; }
      var c = document.querySelector('[data-cdn]');
      if (c) { var l = BT.start - btNow(); if (l > 0) { var tx = cdnTxt(l); if (c.textContent !== tx) { c.textContent = tx; c.className = /\d/.test(tx) ? '' : 'w'; c.style.animation = 'none'; void c.offsetWidth; c.style.animation = ''; try { /\d/.test(tx) && navigator.vibrate && navigator.vibrate(40); } catch (e) {} } } else render('battle', { top: false }); }
      var r = document.querySelector('[data-btleft]'); if (r) r.textContent = Math.max(0, Math.ceil(BT.fin - btNow()));
    }, 150);
  }
  /** Compte à rebours : « Prêts ? », puis 3, 2, 1, OK ! */
  function cdnTxt(l) { return l > 3.5 ? _t('Prêts ?') : (l > 0.5 ? String(Math.ceil(l - 0.5)) : _t('OK !')); }
  function viewBattle() {
    var b = BT, m = me(), my = b.rep[m.id], q = b.question || {}, other = m.id === b.a ? b.b : b.a;
    var h = '<div class="qscreen battle"><div class="qtop"><button class="icon-btn light" data-a="home" aria-label="' + _t('Retour au plateau') + '">' + svg('back', '#fff', 20) + '</button><span class="t">Battle · ' + b.montant + ' $</span><span class="qsp" aria-hidden="true"></span></div>';
    h += '<div class="bvs"><b>' + esc(b.noms[b.a]) + '</b><span>vs</span><b>' + esc(b.noms[b.b]) + '</b></div>';
    var left = b.start - btNow();
    if (!b.fini && left > 0) return h + '<div class="cdn"><b data-cdn' + (/\d/.test(cdnTxt(left)) ? '' : ' class="w"') + '>' + cdnTxt(left) + '</b><span>' + _t('Prépare-toi : la question arrive. Le premier qui touche la bonne réponse gagne.') + '</span></div></div>';
    h += '<div class="sheet"><section class="qbox">' + qStatement(q);
    var good = b.bonnes || [], open = !b.fini && !my;
    h += '<div class="choices">' + (q.choix || []).map(function (c) {
      var cls = b.fini ? (good.indexOf(c.lettre) >= 0 ? ' good' : '') : (btPick.indexOf(c.lettre) >= 0 ? ' sel' : '');
      return '<button type="button" class="choice' + cls + '" data-a="bchoice" data-l="' + esc(c.lettre) + '"' + (open ? '' : ' disabled') + '><i>' + esc(c.lettre) + '</i><span>' + esc(c.texte) + '</span></button>';
    }).join('') + '</div></section>';
    if (b.fini) {
      var win = b.gagnant === m.id;
      h += '<div class="result ' + (win ? 'ok' : 'ko') + '" role="status">' + esc(b.message) + '</div>';
      h += '<p class="muted" style="margin:0;font-size:13px">' + _t('Le banquier fait les paiements.') + '</p>';
      h += '<div class="spacer"></div><button class="btn dark full" data-a="home">' + _t('Retour au plateau') + '</button>';
    } else if (my) {
      h += '<div class="result ko" role="status">' + _t('Raté : tu ne peux plus répondre. ') + esc(b.noms[other]) + _t(' peut encore trouver…') + '</div>';
    } else {
      if ((q.nb_bonnes || 1) > 1) h += '<p class="muted">' + q.nb_bonnes + _t(' bonnes réponses : touche-les, puis valide.') + '</p><button class="btn dark full" data-a="bvalid">' + _t('Valider') + '</button>';
      h += '<p class="muted" style="text-align:center">' + _t('Temps restant : ') + '<b data-btleft>' + Math.max(0, Math.ceil(b.fin - btNow())) + '</b> s</p>';
    }
    return h + '</div></div>';
  }
  var btBusy = false;
  function battleAnswer(letters) {
    if (btBusy || !letters.length || !BT) return; btBusy = true;
    document.querySelectorAll('[data-a="bchoice"]').forEach(function (x) { if (letters.indexOf(x.getAttribute('data-l')) >= 0) x.classList.add('sel'); });
    api('battle', { op: 'repondre', tirage: BT.tirage, choix: letters }).then(function (r) {
      btBusy = false; BT = r.battle; btOff = BT.maintenant - Date.now() / 1000; render('battle', { top: false });
      try { navigator.vibrate && navigator.vibrate(60); } catch (e) {}
    }).catch(function (e) { btBusy = false; fail(e); refresh(true); });
  }
  function battleSheet() {
    var others = players().filter(function (j) { return !j.moi; });
    if (!others.length) { toast(_t('Aucun autre joueur sur le plateau.')); return; }
    var L = appli() ? D.lancer : null, c = L && L.j === me().id && L.case && L.case.action === 'battle' ? L.case : null;
    var st = { m: c ? c.mise : 0, adv: c && c.adversaire ? c.adversaire.id : 0 };
    var m = modal('<div id="bt-box"></div>');
    function draw() {
      var ok = st.m && st.adv;
      var h = '<h2>' + svg('swords', '#B83E58', 24) + _t(' Battle</h2><p>Tu défies un concurrent. La même question à choix apparaît en même temps sur vos deux téléphones, après un compte à rebours 3-2-1. Le premier qui touche la bonne réponse gagne le montant. Personne : chacun verse 100 $ à la banque.</p>');
      h += _t('<p class="sec-title">Montant de la case</p>') + '<div class="seg">' + [100, 150, 250].map(function (v) { return '<button class="btn' + (st.m === v ? ' on' : '') + '" data-m="' + v + '"' + (c ? ' disabled' : '') + '>' + v + ' $</button>'; }).join('') + '</div>';
      h += _t('<p class="sec-title">Tu défies</p>') + '<div class="chips">' + others.map(function (j) { return '<button class="btn pl' + (st.adv === j.id ? ' on' : '') + '" data-adv="' + j.id + '"' + (c && c.adversaire ? ' disabled' : '') + '><span class="dot" style="background:' + esc(j.hex) + '"></span>' + esc(j.prenom) + '</button>'; }).join('') + '</div>';
      if (c && c.adversaire) h += '<p class="muted" style="font-size:13px">' + _t('Case Battle 100 $ : tu défies le joueur sur ta droite.') + '</p>';
      h += '<button class="btn dark full" data-x="go"' + (ok ? '' : ' disabled') + '>' + _t('Lancer le Battle') + '</button><button class="btn full" data-close>' + _t('Annuler') + '</button>';
      m.querySelector('#bt-box').innerHTML = h;
    }
    draw();
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var t = e.target.closest('[data-m],[data-adv],[data-x]'); if (!t || t.disabled) return;
      if (t.hasAttribute('data-m')) st.m = +t.getAttribute('data-m');
      else if (t.hasAttribute('data-adv')) st.adv = +t.getAttribute('data-adv');
      else {
        if (busy) return; busy = true;
        api('battle', { op: 'lancer', montant: st.m, adversaire: st.adv }).then(function (r) { busy = false; closeModal(); openBattle(r.battle); }).catch(function (er) { busy = false; toast(er.message); });
        return;
      }
      draw();
    });
  }

  /** Après chaque état : Battle, question du propriétaire, question prise par le propriétaire. Vrai si l'écran a changé. */
  function onLive(d) {
    if (d.battle) {
      var b = d.battle;
      if (screen === 'battle' && BT && BT.tirage === b.tirage) {
        var changed = JSON.stringify([b.rep, b.fini, (b.question || {}).choix]) !== JSON.stringify([BT.rep, BT.fini, (BT.question || {}).choix]);
        BT = b; btOff = b.maintenant - Date.now() / 1000;
        if (changed) render('battle', { top: false });
        return true;
      }
      if (!b.fini && !btDone[b.tirage]) { btDone[b.tirage] = 1; closeModal(); toast(_t('Battle ! Prépare-toi.')); openBattle(b); return true; }
      if (b.fini && !btDone['f' + b.tirage] && screen !== 'battle') { btDone['f' + b.tirage] = 1; btDone[b.tirage] = 1; toast(b.message); }
    }
    if (d.offre_proprio && offreSeen !== d.offre_proprio.tirage && !document.querySelector('.modal')) {
      offreSeen = d.offre_proprio.tirage; ownerOffer(d.offre_proprio);
    }
    if (d.pour_moi && Q && Q.d && Q.d.tirage === d.pour_moi.tirage) {
      var was = Q.taken && Q.taken.verdict;
      Q.taken = d.pour_moi;
      if (screen === 'question' && (!was || was !== d.pour_moi.verdict)) {
        if (d.pour_moi.verdict) Q.result = { message: d.pour_moi.message, verdict: d.pour_moi.verdict };
        render('question', { top: false });
      }
    }
    return false;
  }

  function seqSummary() {
    var ok = Q.seq.results.filter(function (r) { return r === 'juste'; }).length, n = Q.seq.results.length;
    var labels = Q.seq.labels;
    var lines = Q.seq.results.map(function (r, i) { return '<li>' + esc(labels[i] || (_t('Question ') + (i + 1))) + ' : <b>' + (r === 'juste' ? 'juste' : 'faux') + '</b></li>'; }).join('');
    return '<h2>' + ok + _tn(ok, ' juste', ' justes') + _t(' sur ') + n + '</h2><ul style="margin:0;padding-left:20px;line-height:1.6">' + lines + _t('</ul><p><b>Rappel de la carte :</b> ') + esc(Q.seq.card.texte) + '</p>';
  }

  /* ------------------------------------------------------------ Chance */

  var TYPE_LABEL = { immediate: _t('Chance · Effet immédiat'), question: _t('Chance · Questions'), quarantaine: _t('Chance · Quarantaine'), code: _t('Chance · Code à activer') };

  function viewChance() {
    var c = C.card, code = c.type === 'code';
    var h = '<div class="qscreen chance"><div class="qtop"><button class="icon-btn light" data-a="home" aria-label="Retour au plateau">' + svg('back', '#fff', 20) + _t('</button><span class="t">Carte Chance</span><span class="qsp" aria-hidden="true"></span></div><div style="height:12px"></div><div class="sheet">');
    h += '<article class="ccard' + (code ? _t(' keep') : '') + '"><div class="top">' + svg('bolt', code ? '#3D3200' : '#fff', 18) + esc(TYPE_LABEL[c.type] || _t('Chance')) + '</div><div class="body"><h2>' + esc(c.titre) + '</h2><p>' + esc(c.texte) + '</p></div></article>';
    if (C.msg) h += '<div class="result ok" role="status">' + esc(C.msg) + '</div>';
    h += '<div class="spacer"></div>';
    if (C.done) {
      h += _t('<button class="btn dark full" data-a="home">Retour au plateau</button>');
    } else if (code) {
      h += _t('<p class="muted" style="margin:0;font-size:13px">La carte reste dans « Mes codes à activer ». Touche-la au bon moment pour l\'utiliser, ou cède-la à un autre joueur.</p><button class="btn dark full" data-a="home">Garder dans ma main</button>');
    } else if (c.type === 'question') {
      h += _t('<button class="btn dark full" data-a="cstart">Tirer ') + (c.nb_questions > 1 ? _t('les ') + c.nb_questions + _t(' questions') : _t('la question')) + '</button>';
    } else if (c.type === 'quarantaine') {
      h += _t('<button class="btn dark full" data-a="capply">Aller en quarantaine</button>');
    } else if (c.action) {
      h += _t('<button class="btn dark full" data-a="capply">Appliquer la carte</button>');
    } else {
      h += _t('<button class="btn dark full" data-a="capply">C\'est fait</button>');
    }
    return h + '</div></div>';
  }

  /* ------------------------------------------------------------ Titres */

  function titleCard(t) {
    var rows = _t('<div><span>Prix d\'achat</span><b>') + esc(t.prix) + ' $</b></div>';
    if (t.type === 'service') {
      rows += _t('<div><span>Prestations à encaisser</span><b>') + esc(t.frais) + ' $</b></div>';
      String(t.bareme || '').split(',').forEach(function (v, i) {
        if (v) rows += '<div class="' + (i + 1 === t.groupe_possedes ? 'cur' : 'sub') + '"><span>' + (i + 1) + _tn(i + 1, ' service possédé', ' services possédés') + '</span><b>' + esc(v) + ' $</b></div>';
      });
    } else {
      rows += _t('<div><span>Prestations en cas de mauvaise réponse</span><b>') + esc(t.frais_base) + _t(' $</b></div><div><span>Groupe complet</span><b>') + esc(t.frais_base * 2) + ' $</b></div>';
      rows += _t('<div><span>Valeur hypothécaire</span><b>') + esc(t.hypotheque) + ' $</b></div>';
    }
    var state = t.hypothequee ? _t('<span class="tag">Hypothéquée : aucun frais</span>') : (t.complet ? _t('<span class="tag ok">Groupe complet : frais doublés</span>') : '');
    var prog = '';
    if (t.type !== 'service' && t.groupe_total > 1) {
      prog = '<div class="progress" style="grid-template-columns:repeat(' + t.groupe_total + _t(',1fr)" aria-label="') + t.groupe_possedes + _t(' sur ') + t.groupe_total + ' du groupe">';
      var on = ink(t.couleur) === '#fff' ? _t('rgba(255,255,255,.95)') : _t('rgba(27,30,34,.85)'), off = ink(t.couleur) === '#fff' ? _t('rgba(255,255,255,.3)') : _t('rgba(27,30,34,.2)');
      for (var i = 0; i < t.groupe_total; i++) prog += '<span style="background:' + (i < t.groupe_possedes ? on : off) + '"></span>';
      prog += '</div>';
    }
    return '<article class="title-card"><div class="top" style="background:' + esc(t.couleur) + _t(';color:') + ink(t.couleur) + '"><small>' + (t.type === 'service' ? _t('Service complémentaire') : _t('Titre de propriété') + (t.groupe ? ' · ' + esc(t.groupe) : '')) + '</small><b>' + esc(t.nom) + '</b>' + prog + '</div>' + (t.logo ? '<div class="tlogo' + (t.type === 'service' ? _t(' svc') : '') + '"><img src="' + esc(t.logo) + '" alt=""></div>' : '') +
      '<div class="rows">' + rows + '</div>' + (state ? '<div style="padding:0 16px 10px">' + state + '</div>' : '') +
      '<div class="acts one"><button class="btn dark" data-a="tgive" data-id="' + t.possession + '" data-n="' + esc(t.nom) + _t('">Céder à un joueur</button></div>') + (t.type === 'service' ? '' : _t('<p class="muted hint">Hypothéquer ou lever l\'hypothèque : va voir le banquier.</p>')) + '</div></article>';
  }

  function viewTitles() {
    var m = me(), tit = m.titres || [];
    var h = '<div class="qscreen quar"><div class="qtop"><button class="icon-btn light" data-a="home" aria-label="Retour au plateau">' + svg('back', '#fff', 20) + _t('</button><span class="t">Mes titres de propriété</span><span class="qsp" aria-hidden="true"></span></div><div style="height:12px"></div><div class="sheet">');
    var bq = banker();
    h += '<div class="band info">' + svg('bank', '#0B5F67', 18) + '<span>' + (m.banquier ? _t('Tu es le banquier : tes propres achats se font aussi dans « Banque ».') : _t('Le banquier') + (bq ? ' (' + esc(bq.prenom) + ')' : '') + _t(' ajoute ici les entreprises que tu achètes.')) + '</span></div>';
    h += tit.length ? tit.map(titleCard).join('') : _t('<p class="muted" style="margin:0">Aucun titre pour l\'instant.</p>');
    var others = (D.plateau || []).filter(function (o) { return o.joueur !== m.id; });
    if (others.length) {
      h += _t('<p class="sec-title">Chez les autres joueurs</p><div class="list">') + others.map(function (o) {
        return '<div class="tline"><span class="bar" style="background:' + esc(o.couleur) + '"></span>' + logoTag(o, 'sm') + '<span class="n">' + esc(o.nom) + '</span><span class="r">' + esc(o.prenom) + (o.hypothequee ? _t(' · hypothéquée') : '') + '</span></div>';
      }).join('') + '</div>';
    }
    return h + '</div></div>';
  }

  /* ------------------------------------------------------------ Feuilles */

  /** Comme sur iPhone : tirer la fenêtre vers le bas (depuis le haut) la referme. */
  function swipeClose(panel, onClose) {
    if (!panel) return;
    var y0 = 0, dy = 0, t0 = 0, on = false;
    panel.addEventListener('touchstart', function (e) {
      if (e.touches.length !== 1 || (!e.target.closest('.grab') && panel.scrollTop > 0)) return;
      y0 = e.touches[0].clientY; dy = 0; t0 = Date.now(); on = true; panel.style.transition = 'none';
    }, { passive: true });
    panel.addEventListener('touchmove', function (e) {
      if (!on) return;
      dy = e.touches[0].clientY - y0;
      if (dy <= 0) { panel.style.transform = ''; return; }
      if (e.cancelable) e.preventDefault();
      panel.style.transform = 'translateY(' + dy + 'px)';
    }, { passive: false });
    function end() {
      if (!on) return; on = false;
      var v = dy / Math.max(1, Date.now() - t0);
      panel.style.transition = 'transform .22s ease';
      if (dy > 110 || (dy > 40 && v > 0.6)) { panel.style.transform = 'translateY(110%)'; setTimeout(onClose, 200); }
      else panel.style.transform = '';
    }
    panel.addEventListener('touchend', end); panel.addEventListener('touchcancel', end);
  }

  function modal(html) {
    closeModal();
    var m = document.createElement('div'); m.className = 'modal'; m.setAttribute('role', 'dialog'); m.setAttribute('aria-modal', 'true');
    m.innerHTML = '<div class="box"><div class="grab" aria-hidden="true"></div><button type="button" class="mx" aria-label="' + _t('Fermer') + '">×</button>' + html + '</div>';
    m.addEventListener('click', function (e) { if (e.target === m || e.target.closest('.mx')) closeModal(); });
    document.body.appendChild(m);
    swipeClose(m.querySelector('.box'), closeModal);
    var f = m.querySelector('.box > :not(.mx) button, .box > button:not(.mx), input'); if (f) f.focus({ preventScroll: true });
    m.querySelector('.box').scrollTop = 0;
    return m;
  }
  var curSig = '';
  function closeModal() {
    var m = document.querySelector('.modal'); if (m) m.remove();
    // Ce qui a changé pendant que la fenêtre était ouverte s'affiche à sa fermeture.
    setTimeout(function () {
      if (!document.querySelector('.modal') && curSig && curSig !== lastSig && (screen === 'home' || screen === 'titles' || screen === 'bank' || screen === 'players')) {
        lastSig = curSig; var y = window.scrollY; render(screen, { top: false }); window.scrollTo(0, y);
      }
    }, 0);
  }

  function pickPlayer(title, cb) {
    var list = players().filter(function (j) { return !j.moi; });
    if (!list.length) { toast(_t('Aucun autre joueur sur le plateau.')); return; }
    var m = modal('<h2>' + esc(title) + '</h2><div class="list">' + list.map(function (j) {
      return '<button class="tline" data-p="' + j.id + '"><span class="bar" style="background:' + esc(j.hex) + '"></span><span class="n">' + esc(j.prenom) + '</span></button>';
    }).join('') + _t('</div><button class="btn full" data-close>Annuler</button>'));
    m.addEventListener('click', function (e) {
      var b = e.target.closest('[data-p]'); if (b) { closeModal(); cb(parseInt(b.getAttribute('data-p'), 10)); }
      if (e.target.closest('[data-close]')) closeModal();
    });
  }

  function codeSheet(c) {
    var how = {
      code_promo: _t('Active-la avant de tirer une Carte Question sur l\'entreprise d\'un concurrent.'),
      code_heures_sup: _t('Active-la avant de tirer une Carte Question : le chrono sera doublé.'),
      code_autre_question: _t('Elle s\'utilise pendant une Carte Question, avant de répondre : un bouton apparaît alors sous la question.'),
      code_seconde_chance: _t('Elle s\'utilise juste après une mauvaise réponse : un bouton apparaît alors sous le résultat.'),
      code_sortie_quarantaine: _t('Active-la quand tu es en Zone quarantaine pour sortir sans répondre.')
    }[c.action] || _t('Active-la au bon moment et montre-la aux autres joueurs.');
    var canUse = !c.active && c.action !== 'code_autre_question' && c.action !== 'code_seconde_chance' && (c.action !== 'code_sortie_quarantaine' || me().quarantaine);
    var m = modal('<article class="ccard keep"><div class="top">' + svg('bolt', '#3D3200', 18) + _t('Code à activer</div><div class="body"><h2>') + esc(c.titre) + '</h2><p>' + esc(c.texte) + '</p></div></article><p class="muted" style="font-size:13px">' + esc(how) + '</p>' +
      (c.active ? _t('<p><b>Activée :</b> elle s\'appliquera à ta prochaine Carte Question.</p><button class="btn full" data-x="annuler">Désactiver</button>') : '') +
      (canUse ? _t('<button class="btn dark full" data-x="activer">Activer</button>') : '') +
      (c.active ? '' : _t('<button class="btn full" data-x="ceder">Céder à un joueur</button>')) + _t('<button class="btn ghost full" data-close>Fermer</button>'));
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var x = e.target.closest('[data-x]'); if (!x) return;
      var op = x.getAttribute('data-x');
      if (op === 'ceder') { closeModal(); pickPlayer(_t('Céder « ') + c.titre + ' » à…', function (to) { act('code', { op: 'ceder', main: c.main_id, to: to }); }); return; }
      closeModal(); act('code', { op: op, main: c.main_id });
    });
  }

  function groupsOf(list) {
    var groups = {}, order = [];
    list.forEach(function (t) { var g = t.type === 'service' ? _t('Services complémentaires') : (t.groupe || _t('Entreprises')); if (!groups[g]) { groups[g] = []; order.push(g); } groups[g].push(t); });
    return order.map(function (g) { return { nom: g, items: groups[g] }; });
  }

  function viewBank() {
    var free = (D.catalogue || []).filter(function (t) { return t.libre; });
    var sold = D.plateau || [];
    var h = '<div class="qscreen bank"><div class="qtop"><button class="icon-btn" data-a="home" aria-label="Retour au plateau">' + svg('back', '#1B1E22', 20) + _t('</button><span class="t">Banque</span><span class="qsp" aria-hidden="true"></span></div><div style="height:12px"></div><div class="sheet">');
    h += '<div class="band dark">' + svg('bank', '#FFE500', 18) + _t('<span>Garde l\'argent de la banque séparé de ta fortune personnelle.</span></div>');
    h += '<button class="btn dark full" data-a="sell"' + (free.length ? '' : _t(' disabled')) + '>' + svg('plus', '#FFE500', 18) + _t(' Vendre un titre · ') + free.length + _tn(free.length, ' libre', ' libres') + '</button>';
    h += '<button class="btn full" data-a="players">' + _t('Joueurs, titres et argent estimé') + '</button>';
    h += _t('<button class="btn full" data-a="setbank">Passer la banque à un autre joueur</button>');
    h += _t('<p class="muted" style="margin:0;font-size:13px">Le joueur refuse d\'acheter ? Mets l\'entreprise aux enchères, puis vends-la au gagnant pour le montant de son enchère.</p>');
    h += _t('<p class="sec-title">Titres vendus · ') + sold.length + '</p>';
    if (!sold.length) h += _t('<p class="muted" style="margin:0">Aucun titre vendu pour l\'instant.</p>');
    players().forEach(function (j) {
      var mine = sold.filter(function (o) { return o.joueur === j.id; });
      if (!mine.length) return;
      h += '<p class="sub-title"><i style="background:' + esc(j.hex) + '"></i>' + esc(j.prenom) + (j.moi ? _t(' (moi)') : '') + '</p><div class="list">' + mine.map(function (o) {
        return '<button class="tline" data-a="banktitle" data-id="' + o.possession + '"><span class="bar" style="background:' + esc(o.couleur) + '"></span>' + logoTag(o, 'sm') + '<span class="n">' + esc(o.nom) + '</span><span class="r">' + (o.hypothequee ? _t('<span class="tag">Hypothéquée</span>') : (o.type === 'service' ? _t('Service') : _t('Hyp. ') + esc(o.valeur) + ' $')) + '</span></button>';
      }).join('') + '</div>';
    });
    return h + '</div></div>';
  }

  function sellSheet() {
    var free = (D.catalogue || []).filter(function (t) { return t.libre; });
    var html = _t('<h2>Quel titre vends-tu ?</h2>');
    groupsOf(free).forEach(function (g) {
      html += '<p class="sec-title">' + esc(g.nom) + '</p><div class="list">' + g.items.map(function (t) {
        return '<button class="tline" data-t="' + t.id + '"><span class="bar" style="background:' + esc(t.couleur) + '"></span>' + logoTag(t, 'sm') + '<span class="n">' + esc(t.nom) + '</span><span class="r">' + (t.prix ? esc(t.prix) + ' $' : '') + '</span></button>';
      }).join('') + '</div>';
    });
    var m = modal(html + _t('<button class="btn full" data-close>Annuler</button>'));
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var b = e.target.closest('[data-t]'); if (!b) return;
      var id = parseInt(b.getAttribute('data-t'), 10);
      sellTo(free.filter(function (t) { return t.id === id; })[0]);
    });
  }

  function sellTo(t, auction) {
    var cur = D.tour;
    var m = modal(_t('<h2>Vendre ') + esc(t.nom) + '</h2>' + (t.type === 'service' || auction ? '' : '<p class="muted" style="margin:0;font-size:13px">' + _t('Le joueur qui veut acheter une entreprise touche « J\'achète » sur son téléphone : il répond à une question (juste = moitié prix) et l\'achat se fait tout seul. Ici : la vente aux enchères (montant de l\'enchère, sans question).') + '</p>') +
      '<label class="amount"><span>' + (auction || t.type !== 'service' ? _t('Montant de l\'enchère') : _t('Prix')) + '</span><input type="text" inputmode="numeric" id="sellpx" value="' + esc(t.prix) + '"> $</label><p class="sec-title">' + _t('À quel joueur ?') + '</p><div class="list">' + players().map(function (j) {
      return '<button class="tline" data-p="' + j.id + '"><span class="bar" style="background:' + esc(j.hex) + '"></span><span class="n">' + esc(j.prenom) + (j.moi ? _t(' (moi)') : '') + '</span><span class="r">' + (j.id === cur ? _t('joue maintenant') : '') + '</span></button>';
    }).join('') + _t('</div><button class="btn full" data-close>Annuler</button>'));
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var b = e.target.closest('[data-p]'); if (!b) return;
      var px = parseInt(String((document.getElementById('sellpx') || {}).value || '').replace(/[^0-9]/g, ''), 10);
      if (isNaN(px)) { toast(_t('Écris le montant.')); return; }
      closeModal(); act('titre', { op: 'vendre', titre: t.id, to: parseInt(b.getAttribute('data-p'), 10), prix: px });
    });
  }

  // Sans les dés de l'appli : le joueur choisit l'entreprise libre sur laquelle il est.
  function buyPick() {
    var free = (D.catalogue || []).filter(function (t) { return t.libre; }); // 1.15.0 : services aussi
    if (!free.length) { toast(_t('Plus aucune entreprise libre.')); return; }
    var html = _t('<h2>Sur quelle entreprise es-tu ?</h2><p class="muted" style="margin:0;font-size:13px">Tu réponds à une question : juste, tu l\'achètes à moitié prix ; faux, au prix plein.</p>');
    groupsOf(free).forEach(function (g) {
      html += '<p class="sec-title">' + esc(g.nom) + '</p><div class="list">' + g.items.map(function (t) {
        return '<button class="tline" data-t="' + t.id + '"><span class="bar" style="background:' + esc(t.couleur) + '"></span>' + logoTag(t, 'sm') + '<span class="n">' + esc(t.nom) + '</span><span class="r">' + Math.floor(t.prix / 2) + ' / ' + t.prix + ' $</span></button>';
      }).join('') + '</div>';
    });
    var m = modal(html + _t('<button class="btn full" data-close>Annuler</button>'));
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var b = e.target.closest('[data-t]'); if (!b) return;
      closeModal(); stopEnd(); Q = null; drawQuestion('achat', '', { titre: parseInt(b.getAttribute('data-t'), 10) });
    });
  }

  // 1.13.0 : joueurs et titres (tout le monde) ; argent estimé et mouvements (banquier).
  function viewPlayers() {
    var bk = !!me().banquier, cp = D.comptes || {}, sold = D.plateau || [];
    var h = '<div class="qscreen quar"><div class="qtop"><button class="icon-btn light" data-a="home" aria-label="Retour au plateau">' + svg('back', '#fff', 20) + _t('</button><span class="t">Joueurs et titres</span><span class="qsp" aria-hidden="true"></span></div><div style="height:12px"></div><div class="sheet">');
    if (bk) h += '<div class="band info">' + svg('bank', '#0B5F67', 18) + '<span>' + _t('Argent estimé : l\'appli compte ce qu\'elle voit passer (achats, frais, Battle, hypothèques, cartes Chance simples ; GO et taxes avec les dés de l\'appli). Les billets restent la référence : corrige si besoin.') + '</span></div>';
    players().forEach(function (j) {
      var mine = sold.filter(function (o) { return o.joueur === j.id; });
      var ent = mine.filter(function (o) { return o.type !== 'service'; }), svc = mine.filter(function (o) { return o.type === 'service'; });
      var c = cp[String(j.id)];
      h += '<article class="pcard"><header><i style="background:' + esc(j.hex) + '"></i><b>' + esc(j.prenom) + (j.moi ? _t(' (moi)') : '') + '</b>' + (j.banquier ? _t('<span class="bk">banquier</span>') : '') + '<span class="pc-n">' + ent.length + _tn(ent.length, ' entreprise', ' entreprises') + ' · ' + svc.length + _tn(svc.length, ' service', ' services') + '</span></header>';
      if (bk && c) {
        h += '<div class="pmoney"><span>' + _t('Argent estimé') + '</span><b>' + money(c.argent) + '</b><button class="btn sm" data-a="pcorr" data-id="' + j.id + '">' + _t('Corriger') + '</button></div>';
      }
      h += mine.length ? '<div class="list">' + mine.map(function (o) {
        return '<div class="tline st"><span class="bar" style="background:' + esc(o.couleur) + '"></span>' + logoTag(o, 'sm') + '<span class="n">' + esc(o.nom) + '<small>' + esc(o.type === 'service' ? _t('Service') : o.groupe) + '</small></span><span class="r">' + (o.hypothequee ? _t('<span class="tag">Hypothéquée</span>') : esc(o.prix) + ' $') + '</span></div>';
      }).join('') + '</div>' : _t('<p class="muted" style="margin:4px 0 0;font-size:13px">Aucun titre pour l\'instant.</p>');
      if (bk && c && c.lignes && c.lignes.length) {
        h += '<details class="mvts"><summary>' + _t('Derniers mouvements') + '</summary>' + c.lignes.map(function (l) { return '<div><span>' + esc(l.motif) + '</span><b class="' + (l.m < 0 ? 'neg' : 'pos') + '">' + (l.m > 0 ? '+' : '−') + money(Math.abs(l.m)) + '</b></div>'; }).join('') + '</details>';
      }
      h += '</article>';
    });
    return h + '</div></div>';
  }
  function moneySheet(jid) {
    var j = player(jid) || {}, c = (D.comptes || {})[String(jid)] || {};
    var m = modal('<h2>' + _t('Argent de ') + esc(j.prenom || '') + '</h2><p class="muted" style="margin:0;font-size:13px">' + _t('Compte ses billets et tape le total. L\'appli repart de ce montant.') + '</p><label class="amount"><span>' + _t('Total') + '</span><input type="text" inputmode="numeric" id="corrm" value="' + esc(c.argent) + '"> $</label><button class="btn dark full" data-x>' + _t('Enregistrer') + '</button><button class="btn full" data-close>' + _t('Annuler') + '</button>');
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      if (!e.target.closest('[data-x]')) return;
      var v = String((document.getElementById('corrm') || {}).value || '').replace(/[^0-9]/g, '');
      if (v === '') { toast(_t('Écris le montant.')); return; }
      closeModal(); act('compte', { joueur: jid, montant: parseInt(v, 10) }, _t('Argent corrigé.'));
    });
  }

  function bankTitleSheet(pid) {
    var o = (D.plateau || []).filter(function (x) { return x.possession === pid; })[0]; if (!o) return;
    var fd = me().frais_dossier || 0, svc = o.type === 'service';
    var html = '<h2>' + esc(o.nom) + _t('</h2><p class="muted" style="margin:0;font-size:13px">Propriétaire : <b>') + esc(o.prenom) + '</b>' + (svc ? '' : _t(' · valeur hypothécaire ') + esc(o.valeur) + ' $') + '</p>';
    if (!svc && !o.hypothequee) html += _t('<button class="btn dark full" data-x="hypothequer">Hypothéquer<small>La banque verse ') + esc(o.valeur) + ' $ à ' + esc(o.prenom) + '</small></button>';
    if (o.hypothequee) html += _t('<button class="btn dark full" data-x="lever">Lever l\'hypothèque<small>') + esc(o.prenom) + _t(' verse ') + esc(o.valeur + fd) + ' $ (' + esc(o.valeur) + ' $ + ' + esc(fd) + _t(' $ de frais)</small></button>');
    html += _t('<button class="btn ko full" data-x="reprendre">Reprendre le titre<small>Faillite ou erreur de saisie</small></button><button class="btn ghost full" data-close>Fermer</button>');
    var m = modal(html);
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var x = e.target.closest('[data-x]'); if (!x) return;
      var op = x.getAttribute('data-x');
      if (op === 'reprendre') {
        var c = modal(_t('<h2>Reprendre ') + esc(o.nom) + _t(' ?</h2><p>Le titre quitte ') + esc(o.prenom) + _t(' et redevient libre à la vente.</p><button class="btn ko full" data-x="ok">Reprendre</button><button class="btn full" data-close>Annuler</button>'));
        c.addEventListener('click', function (ev) {
          if (ev.target.closest('[data-close]')) { closeModal(); return; }
          if (ev.target.closest('[data-x]')) { closeModal(); act('titre', { op: 'reprendre', possession: pid }); }
        });
        return;
      }
      closeModal(); act('titre', { op: op, possession: pid });
    });
  }

  function endGame() {
    var m = modal(_t('<h2>Terminer la partie ?</h2><p>Le jeu s\'arrête pour <b>tous les joueurs de ce plateau</b>. Plus personne ne pourra tirer de carte.</p><p class="muted" style="margin:0;font-size:13px">Le PDF de toutes les questions vues, avec les réponses, sera créé pour toute la table et pour l\'enseignant.</p><button class="btn ko full" data-x="next">Continuer</button><button class="btn full" data-close>Annuler</button>'));
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      if (!e.target.closest('[data-x]')) return;
      closeModal();
      var c = modal(_t('<h2>Vraiment terminer ?</h2><p>Cette action <b>ne peut pas être annulée</b>.</p><button class="btn ko full" data-x="ok">Oui, terminer la partie</button><button class="btn full" data-close>Non, on continue</button>'));
      c.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-close]')) { closeModal(); return; }
        if (ev.target.closest('[data-x]')) { closeModal(); act('terminer', { confirmation: _t('TERMINER') }); }
      });
    });
  }

  function bankerSheet() {
    var bq = banker(), mine = !!me().banquier, locked = bq && !mine && bq.actif;
    var m = modal(_t('<h2>Qui est le banquier ?</h2><p class="muted" style="margin:0;font-size:13px">Le banquier vend les titres et gère les hypothèques sur son téléphone. Il joue aussi.</p>') +
      (locked ? '<div class="band info"><span>' + _t('Seul le banquier ') + '(' + esc(bq.prenom) + ')' + _t(' peut passer la banque, ou ton enseignant. Si son téléphone ne répond plus depuis 2 minutes, tu peux choisir un nouveau banquier.') + '</span></div>' : '') +
      '<div class="list">' + players().map(function (j) {
      var cur = bq && bq.id === j.id;
      return '<button class="tline" data-p="' + j.id + '" data-n="' + esc(j.prenom) + '"' + (locked || cur ? ' disabled' : '') + '><span class="bar" style="background:' + esc(j.hex) + '"></span><span class="n">' + esc(j.prenom) + (j.moi ? _t(' (moi)') : '') + '</span><span class="r">' + (cur ? _t('banquier') : (locked ? '' : _t('Choisir'))) + '</span></button>';
    }).join('') + _t('</div><button class="btn full" data-close>Annuler</button>'));
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var b = e.target.closest('[data-p]'); if (!b || b.disabled) return;
      var id = parseInt(b.getAttribute('data-p'), 10), n = b.getAttribute('data-n');
      closeModal();
      var c = modal('<h2>' + _t('Nouveau banquier : ') + esc(n) + ' ?</h2><p class="muted" style="margin:0;font-size:14px">' + _t('Donne-lui la caisse de la banque (billets et titres libres). Son téléphone affichera le bouton « Banque ».') + '</p><button class="btn dark full" data-x>' + _t('Oui, ') + esc(n) + _t(' devient le banquier') + '</button><button class="btn full" data-close>' + _t('Annuler') + '</button>');
      c.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-close]')) { closeModal(); return; }
        if (ev.target.closest('[data-x]')) { closeModal(); act('tour', { op: 'banquier', joueur: id }); }
      });
    });
  }

  function orderSheet() {
    var list = players();
    setTimeout(function () {
      document.querySelectorAll('[data-pos]').forEach(function (sel) {
        sel.addEventListener('change', function () { act('des', { op: 'position', joueur: +sel.getAttribute('data-pos'), case: +sel.value }, _t('Position corrigée.')); });
      });
    }, 0);
    var bk = me().banquier;
    var m = modal('<h2>' + _t('Ordre de jeu') + '</h2><p class="muted" style="font-size:13px">' + _t('L\'ordre ne change pas : chacun joue à son tour et tout le monde joue le même nombre de tours.') + ' ' + _t('Tour de table n° ') + (D.manche || 1) + '.' + (bk ? ' ' + _t('Banquier : si l\'appli s\'est décalée, touche le joueur qui doit jouer maintenant.') : '') + '</p><div class="list">' + list.map(function (j) {
      return '<button class="tline" data-p="' + j.id + '"' + (bk ? '' : ' disabled') + '><span class="bar" style="background:' + esc(j.hex) + '"></span><span class="n">' + esc(j.ordre) + '. ' + esc(j.prenom) + '</span><span class="r">' + (j.id === D.tour ? _t('joue maintenant') : esc(j.tours || 0) + ' ' + _t('tour(s)')) + '</span></button>';
    }).join('') + (appli() ? '</div><p class="sec-title">' + _t('Positions des pions') + '</p><p class="muted" style="font-size:13px">' + _t('Si un pion n\'est pas sur la bonne case, corrige-la ici (le banquier pour tous, chacun pour lui).') + '</p><div class="list">' + list.map(function (j) {
      var can = me().banquier || j.moi;
      return '<label class="tline posline"><span class="bar" style="background:' + esc(j.hex) + '"></span><span class="n">' + esc(j.prenom) + '</span><select data-pos="' + j.id + '"' + (can ? '' : ' disabled') + '>' + (D.cases || []).map(function (c) { return '<option value="' + c.i + '"' + (c.i === j.pos ? ' selected' : '') + '>' + esc(c.nom) + '</option>'; }).join('') + '</select></label>';
    }).join('') : '') + _t('</div><p class="sec-title">Banquier</p><div class="list"><button class="tline" data-a="setbank"><span class="bar" style="background:#FFE500"></span><span class="n">') + (banker() ? esc(banker().prenom) : _t('Aucun')) + _t('</span><span class="r">Changer</span></button></div><button class="btn full" data-close>Fermer</button>'));
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      if (e.target.closest('[data-a="setbank"]')) { closeModal(); bankerSheet(); return; }
      if (e.target.closest('select')) return;
      var b = e.target.closest('[data-p]'); if (!b) return;
      closeModal(); act('tour', { op: 'choisir', joueur: parseInt(b.getAttribute('data-p'), 10) });
    });
  }

  function rulesSheet() {
    var langs = '<p class="sec-title">' + _t('Langue de l\'appli et des questions') + '</p><nav class="langs inl">' + [['fr', 'Français'], ['de', 'Deutsch'], ['it', 'Italiano']].map(function (l) {
      return '<button type="button" data-lang2="' + l[0] + '" lang="' + l[0] + '"' + (l[0] === LANG ? ' aria-current="true"' : '') + '>' + l[1] + '</button>';
    }).join('') + '</nav>';
    var m = modal(_t('<h2>Règles et aide</h2>') + langs + _t('<a class="btn full dl" href="') + esc(CFG.livret) + '" target="_blank" rel="noopener">' + svg('down', '#23272D', 18) + _t(' Livret de règles complet (PDF)</a><div class="rules">') +
      (appli() ? _t('<h3>À ton tour</h3><ul><li>Touche <b>Lancer les dés</b> : l\'appli lance les dés et te dit sur quelle case poser ton pion. Double 6 au premier lancer : tu rejoues.</li><li>Entreprise libre : pour l\'acheter, touche <b>J\'achète</b> et réponds à une question. Juste : moitié prix ; faux : prix plein. L\'appli te l\'ajoute ; donne l\'argent au banquier. Si tu ne l\'achètes pas, elle part aux enchères (sans question).</li><li>Entreprise d\'un concurrent : touche <b>Carte Question</b>. Le propriétaire a quelques secondes pour répondre à ta place sur son propre téléphone. L\'appli calcule les frais.</li><li>Case Chance : touche <b>Carte Chance</b>. Si la carte te déplace, l\'appli te dit où poser ton pion.</li><li>Case Battle : touche <b>Battle</b>. La question s\'affiche sur vos deux téléphones après 3-2-1 : le premier qui touche la bonne réponse gagne.</li><li>Termine avec <b>Fin de mon tour</b>. Un pion n\'est pas sur la bonne case ? Corrige-le dans « Ordre de jeu ».</li></ul>') : _t('<h3>À ton tour</h3><ul><li>Lance les dés et avance ton pion sur le plateau.</li><li>Entreprise libre : pour l\'acheter, touche <b>Acheter une entreprise</b>, choisis-la et réponds à une question. Juste : moitié prix ; faux : prix plein. Donne l\'argent au banquier. Si tu ne l\'achètes pas, elle part aux enchères (sans question).</li><li>Entreprise d\'un concurrent : touche <b>Carte Question</b>. Bonne réponse : tu ne paies rien et l\'appli passe au joueur suivant. Mauvaise : tu paies les frais du titre.</li><li>Le propriétaire peut répondre à ta place : touche « Le propriétaire répond » et passe-lui ton téléphone. S\'il a juste, tu paies les frais ; s\'il se trompe, il te verse la moitié des frais.</li><li>Case Chance : touche <b>Carte Chance</b>.</li><li>Case Battle : touche <b>Battle</b>, choisis le montant et ton adversaire. La question s\'affiche sur vos deux téléphones après 3-2-1 : le premier qui touche la bonne réponse gagne.</li><li>Termine avec <b>Fin de mon tour</b>.</li></ul>')) +
      _t('<h3>Banquier</h3><ul><li>Un joueur est aussi le banquier. Il vend les titres, verse l\'argent des hypothèques et encaisse leur levée (valeur hypothécaire + ') + esc(me().frais_dossier || 50) + _t(' $ de frais de dossier).</li><li>Il garde l\'argent de la banque séparé du sien.</li><li>Entre joueurs, vous pouvez vous céder un titre vous-mêmes.</li><li>À la fin, le banquier touche « Terminer la partie » et confirme deux fois : chacun peut alors télécharger le PDF de toutes les questions vues, avec les réponses.</li></ul>') +
      _t('<h3>Chrono et réponses</h3><ul><li>60 secondes, ou 120 secondes pour les questions de maths et de calcul.</li><li>Si les propositions s\'affichent, touche ta réponse : l\'appli dit tout de suite si c\'est juste. Sans réponse à la fin du chrono, c\'est faux.</li><li>Sinon, réponds à voix haute, puis touche « Voir la réponse » : la table valide Juste ou Faux.</li></ul>') +
      _t('<h3>Zone quarantaine</h3><ul><li>Touche <b>Quarantaine</b> quand tu y arrives. À ton tour suivant, réponds juste à une question pour sortir : lance alors les dés et joue la case où tu arrives.</li><li>Après 2 échecs, tu peux payer 200 $. La quarantaine dure 3 tours au maximum.</li></ul>') +
      _t('<h3>Annuler, ordre de jeu</h3><ul><li>Une erreur ? Touche <b>Annuler</b> : tu peux annuler ta dernière action pendant ton tour (sauf un lancer de dés ou une réponse) ; le banquier peut annuler la dernière action du plateau.</li><li>L\'ordre de jeu ne change pas et chacun joue le même nombre de tours. Quand le banquier termine la partie, on finit d\'abord le tour de table.</li></ul>') +
      _t('<h3>Codes à activer</h3><ul><li>Certaines cartes Chance restent dans ton téléphone. Touche-les au bon moment pour les activer, ou cède-les à un autre joueur.</li></ul>') +
      _t('<h3>Groupe complet</h3><ul><li>Tu possèdes toutes les entreprises d\'une couleur : tu encaisses le double des frais sur chacune.</li></ul>') +
      _t('<h3>T\'entraîner</h3><ul><li>Quand un autre joueur répond à une question à choix, tu la vois aussi sur ton téléphone : choisis ta réponse pour t\'entraîner. Ça ne compte pas dans la partie.</li><li>Après sa réponse, tu vois la correction et ton score d\'entraînement de la partie.</li><li>Chaque joueur voit les questions dans la langue de son appli, avec les mêmes lettres A, B, C, D.</li></ul>') +
      _t('</div><button class="btn dark full" data-close>Fermer</button>'));
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) closeModal();
      var lb = e.target.closest('[data-lang2]'); if (!lb) return;
      var l = lb.getAttribute('data-lang2'); if (l === LANG) return;
      api('langue', { l: l }).then(function () { setLang(l); }).catch(fail);
    });
  }

  /* ------------------------------------------------------------ Navigation */

  function render(name, opt) {
    screen = name;
    if (name !== 'question') clearInterval(tick);
    var html = '';
    if (name === 'join') html = viewJoin(opt);
    else if (name === 'register') html = viewRegister(opt);
    else if (name === 'home') html = viewHome();
    else if (name === 'question') html = viewQuestion();
    else if (name === 'chance') html = viewChance();
    else if (name === 'titles') html = viewTitles();
    else if (name === 'bank') html = viewBank();
    else if (name === 'players') html = viewPlayers();
    else if (name === 'end') html = viewEnd();
    else if (name === 'battle') html = viewBattle();
    root.innerHTML = html;
    if (name === 'question') startTick();
    if (opt && opt.top !== false) window.scrollTo(0, 0);
  }
  function go(name) { render(name, { top: true }); }

  // Appli plus ancienne que l'extension (page gardée en cache) : on recharge une fois, adresse neuve.
  function staleCheck(d) {
    var v = d && (d.v || (d.partie && d.partie.v)); if (!v || !CFG.v || v === CFG.v) return false; d = { v: v };
    var k = 'lp_reload_' + d.v;
    try { if (sessionStorage.getItem(k)) return false; sessionStorage.setItem(k, '1'); } catch (e) { return false; }
    var u = new URL(location.href); u.searchParams.set('v', d.v); location.replace(u.toString());
    return true;
  }
  function refresh(force) {
    if (!S.jeton) return Promise.resolve();
    lastFull = Date.now();
    return api('state').then(function (d) {
      if (staleCheck(d)) return;
      D = d;
      if (d.fin) { stopPoll(); closeModal(); if (screen !== 'end') go('end'); return; }
      var sig = JSON.stringify([d.joueurs, d.tour, d.effets, d.moi, d.journal && d.journal[0], d.plateau, d.lancer, d.comptes]);
      if (lastTour !== null && d.tour !== lastTour && d.tour === d.moi.id) {
        toast(_t('C\'est à toi de jouer !'));
        try { if (navigator.vibrate) navigator.vibrate([120, 80, 120]); } catch (e) {}
        document.body.classList.add('myturn'); setTimeout(function () { document.body.classList.remove('myturn'); }, 1600);
      }
      lastTour = d.tour;
      if (autoEnd && d.tour !== d.moi.id) stopEnd();
      if (S.sortieQ && d.tour !== d.moi.id) { delete S.sortieQ; save(); }
      if (onLive(d)) return;
      ownerArrive(d);
      tableQ(d);
      if (screen === 'bank' && !(d.moi && d.moi.banquier)) { closeModal(); go('home'); return; }
      document.title = (d.tour === d.moi.id ? _t('● À toi · ') : '') + _t('LogiPoly');
      var ids = (d.moi.titres || []).map(function (t) { return t.possession; });
      if (myTitles) {
        (d.moi.titres || []).forEach(function (t) { if (myTitles.indexOf(t.possession) < 0) { if (!d.moi.banquier) toast(_t('Nouveau titre : ') + t.nom); if (d.tour === d.moi.id && !autoEnd) { autoEnd = 1; setTimeout(function () { armEnd(); render(screen, { top: false }); }, 0); } } });
      }
      myTitles = ids;
      if ((screen === 'home' || screen === 'titles' || screen === 'bank' || screen === 'players') && !document.querySelector('.modal') && (force || sig !== lastSig)) {
        var y = window.scrollY; render(screen, { top: false }); window.scrollTo(0, y);
      }
      // Une fenêtre ouverte empêche le rafraîchissement : on le refera à sa fermeture (signature gardée).
      curSig = sig;
      if (!document.querySelector('.modal')) lastSig = sig;
    }).catch(fail);
  }
  /*
   * 1.11.0 : on lit d'abord le petit fichier de révision du plateau (fichier statique, très rapide) ;
   * l'état complet n'est demandé que s'il a changé (ou toutes les 15 s). Toute une classe peut jouer sans
   * surcharger le serveur. Sans ce fichier, on revient à l'ancien rythme (toutes les 3 s).
   */
  var pollN = 0, revLast = '', revBusy = false, revFail = 0, lastFull = 0;
  function startPoll() {
    stopPoll();
    poll = setInterval(function () {
      if (document.visibilityState !== 'visible') return;
      pollN++;
      var fast = (BT && !BT.fini) || (Q && Q.d && ((Q.d.meta || {}).proprio_offre || Q.taken) && !(Q.taken && Q.taken.verdict)) || (D && (D.offre_proprio || (D.battle && !D.battle.fini)));
      if (fast) { refresh(); return; }
      var url = D && D.rev;
      if (!url || revFail > 3) { if (pollN % 3 === 0) refresh(); return; }
      if (Date.now() - lastFull > 15000) { refresh(); return; }
      if (revBusy || pollN % 2) return;
      revBusy = true;
      fetch(url + '?t=' + Date.now(), { cache: 'no-store', credentials: 'omit' }).then(function (r) {
        if (!r.ok) throw new Error('rev');
        return r.text();
      }).then(function (t) {
        revBusy = false; revFail = 0;
        if (t !== revLast) { revLast = t; refresh(); }
      }).catch(function () { revBusy = false; revFail++; });
    }, 1000);
  }
  function stopPoll() { clearInterval(poll); poll = null; }

  function act(path, body, okMsg, then) {
    if (busy) return; busy = true;
    return api(path, body).then(function (r) {
      busy = false;
      if (r && r.message) toast(r.message); else if (okMsg) toast(okMsg);
      return refresh(true).then(function () { if (then) then(r); });
    }).catch(function (e) { busy = false; fail(e); });
  }

  function enter() {
    keepAwake();
    return refresh(true).then(function () {
      if (!D) return;
      var want = (D.moi && D.moi.langue) || (EXPLICIT ? LANG : ((D.partie && D.partie.langue) || 'fr'));
      if (want !== LANG) { setLang(want); return; }
      if (D.moi && !D.moi.langue) api('langue', { l: LANG }).catch(function () {});
      startPoll();
      if (D.en_cours) { Q = { d: D.en_cours, at: Date.now() }; render('question'); } else go('home');
    });
  }

  function join(code) {
    code = String(code || '').toUpperCase().replace(/[^A-Z]/g, '');
    return api('join', { code: code, lang: LANG }).then(function (j) {
      if (j.redirect) { location.href = j.redirect; return; }
      S = { code: code }; save();
      if (!EXPLICIT && ((j.partie || {}).langue || 'fr') !== LANG) { setLang(j.partie.langue || 'fr', code); return; }
      render('register', j);
    }).catch(function (e) { render('join', { error: e.message }); });
  }

  /* ---------- Tirages ---------- */

  function drawQuestion(ctx, label, extra) {
    if (busy) return; busy = true;
    api('question', Object.assign({ contexte: ctx || 'normal', label: label || '' }, extra || {})).then(function (d) {
      busy = false; Q = Object.assign(Q && Q.seq ? { seq: Q.seq } : {}, { d: d, at: Date.now() }); render('question');
      refresh();
    }).catch(function (e) { busy = false; fail(e); });
  }

  function choose(letters) {
    if (busy || !Q || Q.result) return; busy = true;
    api('choisir', { tirage: Q.d.tirage, choix: letters }).then(function (r) {
      busy = false; Q.result = r; Q.sel = []; clearInterval(tick);
      if (Q.seq) Q.seq.results[Q.seq.i] = r.verdict;
      try { navigator.vibrate && navigator.vibrate(r.verdict === 'juste' ? 60 : [80, 60, 80]); } catch (e) {}
      render('question', { top: false });
      var el = document.querySelector('.result'); if (el && el.scrollIntoView) el.scrollIntoView({ block: 'center', behavior: 'smooth' });
      refresh();
    }).catch(function (e) { busy = false; fail(e); });
  }

  function reveal() {
    api('answer', { tirage: Q.d.tirage }).then(function (a) { Q.answer = a; render('question', { top: false }); }).catch(fail);
  }

  function verdict(v) {
    if (busy) return; busy = true;
    api('verdict', { tirage: Q.d.tirage, verdict: v }).then(function (r) {
      busy = false; Q.result = r; clearInterval(tick);
      if (Q.seq) Q.seq.results[Q.seq.i] = v;
      render('question', { top: false });
      refresh();
    }).catch(function (e) { busy = false; fail(e); });
  }

  function seqLabel(i) {
    var s = Q.seq; return s.labels[i] || '';
  }

  /* ------------------------------------------------------------ Clics */

  root.addEventListener('submit', function (e) {
    e.preventDefault();
    if (e.target.id === 'f-join') { join(document.getElementById('code').value); return; }
    if (e.target.getAttribute('data-f') === 'argent') {
      var vals = {}, f = e.target, btn = f.querySelector('button');
      f.querySelectorAll('input').forEach(function (i) { vals[i.name] = i.value.replace(/[^0-9]/g, ''); });
      btn.disabled = true;
      api('argent', { argent: vals }).then(function (d) { D = d; render('end', { top: false }); toast(_t('Classement enregistré : le PDF est à jour.')); }).catch(function (er) { btn.disabled = false; toast(er.message); });
      return;
    }
    if (e.target.id === 'f-reg') {
      var sel = root.querySelector('.color.sel');
      var prenom = document.getElementById('prenom').value.trim();
      if (!prenom) { toast(_t('Écris ton prénom.')); return; }
      if (!sel) { toast(_t('Choisis la couleur de ton pion.')); return; }
      var bk = document.getElementById('banquier');
      api('register', { code: S.code, prenom: prenom, couleur: sel.getAttribute('data-c'), banquier: !!(bk && bk.checked), lang: LANG }).then(function (r) {
        S.jeton = r.jeton; save(); enter();
      }).catch(function (err) { toast(err.message); if (err.status === 409) join(S.code); });
    }
  });

  root.addEventListener('click', function (e) {
    var b = e.target.closest('[data-a]'); if (!b || b.disabled) return;
    var a = b.getAttribute('data-a'), id = parseInt(b.getAttribute('data-id') || '0', 10);
    switch (a) {
      case 'color':
        root.querySelectorAll('.color').forEach(function (x) { x.classList.remove('sel'); x.setAttribute('aria-checked', 'false'); });
        b.classList.add('sel'); b.setAttribute('aria-checked', 'true'); break;
      case 'reclaim':
        var mm = modal(_t('<h2>Tu es ') + esc(b.getAttribute('data-n')) + _t(' ?</h2><p>Ce téléphone reprend sa place sur le plateau. L\'ancien téléphone sera déconnecté.</p><button class="btn dark full" data-x="ok">Oui, c\'est moi</button><button class="btn full" data-close>Annuler</button>'));
        mm.addEventListener('click', function (ev) {
          if (ev.target.closest('[data-close]')) { closeModal(); return; }
          if (!ev.target.closest('[data-x]')) return;
          closeModal();
          api('reclaim', { code: S.code, joueur: id, lang: LANG }).then(function (r) { S.jeton = r.jeton; save(); enter(); }).catch(fail);
        });
        break;
      case 'lang': setLang(b.getAttribute('data-l')); break;
      case 'leave': clearTimeout(endPoll); S = {}; save(); render('join'); break;
      case 'argentedit': if (D && D.classement) { D.classement.complet = false; render('end', { top: false }); } break;
      case 'rules': rulesSheet(); break;
      case 'home': C = null; Q = null; go('home'); refresh(true); break;
      case 'titles': go('titles'); break;
      case 'bank': stopEnd(); go('bank'); break;
      case 'sell': sellSheet(); break;
      case 'banktitle': bankTitleSheet(id); break;
      case 'setbank': bankerSheet(); break;
      case 'endgame': endGame(); break;
      case 'order': orderSheet(); break;
      case 'question': stopEnd(); delete S.sortieQ; save(); Q = null; drawQuestion('normal'); break;
      case 'resume': Q = { d: D.en_cours, at: Date.now() }; render('question'); break;
      case 'buyq': stopEnd(); Q = null; drawQuestion('achat', '', { titre: id }); break;
      case 'nobuy': stopEnd(); toast(_t('Le banquier met l\'entreprise aux enchères. Pas de question : le gagnant paie son enchère.')); break;
      case 'buypick': buyPick(); break;
      case 'auction': var at = (D.catalogue || []).filter(function (t) { return t.id === id; })[0]; if (at) sellTo(at, true); break;
      case 'players': go('players'); break;
      case 'journal': journalSheet(0); break;
      case 'tq': if (D.table_q && !D.table_q.verdict) { closeModal(); spectSheet(D.table_q); } break;
      case 'pcorr': moneySheet(id); break;
      case 'qq': stopEnd(); Q = null; drawQuestion('quarantaine'); break;
      case 'qpay': act('quarantaine', { op: 'payer' }); break;
      case 'qenter': stopEnd();
        var qm = modal(_t('<h2>Zone quarantaine</h2><p>Tu arrives en Zone quarantaine ? À ton prochain tour, tu devras répondre juste à une question pour sortir.</p><button class="btn dark full" data-x="ok">Oui, je vais en quarantaine</button><button class="btn full" data-close>Annuler</button>'));
        qm.addEventListener('click', function (ev) {
          if (ev.target.closest('[data-close]')) { closeModal(); return; }
          if (ev.target.closest('[data-x]')) { closeModal(); act('quarantaine', { op: 'entrer' }); }
        });
        break;
      case 'endturn': stopEnd(); delete S.sortieQ; save(); act('tour', { op: 'fin', de: D.tour }); break;
      case 'quit':
        // Double validation : une première fenêtre explique, la seconde confirme.
        var xm = modal(_t('<h2>Quitter le plateau ?</h2><p>Tes titres et tes cartes en main seront retirés de la partie.</p><button class="btn ko full" data-x="ok">Quitter</button><button class="btn full" data-close>Annuler</button>'));
        xm.addEventListener('click', function (ev) {
          if (ev.target.closest('[data-close]')) { closeModal(); return; }
          if (!ev.target.closest('[data-x]')) return;
          var ym = modal(_t('<h2>Vraiment quitter ?</h2><p>Tu quittes le plateau pour de bon : cette action ne peut pas être annulée.</p><button class="btn ko full" data-y="ok">Oui, je quitte le plateau</button><button class="btn full" data-close>Non, je reste</button>'));
          ym.addEventListener('click', function (e2) {
            if (e2.target.closest('[data-close]')) { closeModal(); return; }
            if (e2.target.closest('[data-y]')) { closeModal(); api('quitter').then(function () { var c = S.code; S = { code: c }; save(); stopPoll(); join(c); }).catch(fail); }
          });
        });
        break;
      case 'code':
        var c = (me().main || []).filter(function (x) { return x.main_id === id; })[0]; if (c) codeSheet(c); break;
      case 'usecode':
        if (busy) return; busy = true;
        api('code', { op: 'activer', main: id }).then(function (r) {
          busy = false;
          if (r.question) { Q = { d: r.question, at: Date.now() }; render('question'); }
          if (r.message) toast(r.message);
          refresh();
        }).catch(function (err) { busy = false; fail(err); });
        break;
      case 'qback': go('home'); refresh(true); break;
      case 'reveal': reveal(); break;
      case 'pick':
        if (!Q || Q.result) break;
        var L = b.getAttribute('data-l');
        if ((Q.d.question.nb_bonnes || 1) > 1) {
          Q.sel = Q.sel || []; var ix = Q.sel.indexOf(L);
          if (ix >= 0) Q.sel.splice(ix, 1); else Q.sel.push(L);
          render('question', { top: false });
        } else choose([L]);
        break;
      case 'pickok': if (Q && Q.sel && Q.sel.length) choose(Q.sel.slice()); break;
      case 'owner':
        api('owner', { tirage: Q.d.tirage }).then(function () { Q.owner = true; render('question', { top: false }); toast(_t('Passe ton téléphone au propriétaire.')); }).catch(fail); break;
      case 'verdict': verdict(b.getAttribute('data-v')); break;
      case 'seqnext':
        Q.seq.i++; var s = Q.seq; Q = { seq: s }; drawQuestion('chance', seqLabel(s.i)); break;
      case 'stopend': stopEnd(); break;
      case 'battle': stopEnd(); delete S.sortieQ; save(); battleSheet(); break;
      case 'roll': rollDice(); break;
      case 'desmode': act('des', { op: 'mode', mode: b.getAttribute('data-m') }); break;
      case 'undo': undoSheet(); break;
      case 'btopen': if (D.battle) openBattle(D.battle); break;
      case 'pickcase': var pc = document.getElementById('pickc'); if (pc) act('des', { op: 'case', case: +pc.value }); break;
      case 'quicksell':
        var qs = D.lancer && D.lancer.case; if (!qs || busy) break; busy = true;
        api('titre', { op: 'vendre', titre: qs.titre, to: D.lancer.j }).then(function (r) { busy = false; if (r.message) toast(r.message); refresh(true); }).catch(function (e) { busy = false; fail(e); });
        break;
      case 'bchoice':
        var l = b.getAttribute('data-l');
        if ((BT.question.nb_bonnes || 1) > 1) { var k = btPick.indexOf(l); if (k < 0) btPick.push(l); else btPick.splice(k, 1); render('battle', { top: false }); }
        else battleAnswer([l]);
        break;
      case 'bvalid': battleAnswer(btPick); break;
      case 'rejoue': Q = null; go('home'); act('tour', { op: 'choisir', joueur: me().id }, _t('Tu rejoues : lance les dés.')); break;
      case 'qdone':
        if (Q && Q.d && Q.d.contexte === 'quarantaine' && Q.result && Q.result.verdict === 'juste' && Q.result.libre) { S.sortieQ = Q.d.tirage; save(); }
        else if (Q && Q.d && Q.d.contexte !== 'battle' && Q.result && !Q.result.tour_suivant) setTimeout(armEnd, 50);
        if (Q.seq) {
          var sm = modal(seqSummary() + _t('<button class="btn dark full" data-close>Retour au plateau</button>'));
          sm.addEventListener('click', function (ev) { if (ev.target.closest('[data-close]')) { closeModal(); Q = null; go('home'); refresh(true); } });
        } else { Q = null; go('home'); refresh(true); }
        break;
      case 'chance':
        if (busy) return; busy = true; stopEnd();
        api('chance').then(function (card) { busy = false; C = { card: card }; go('chance'); refresh(); }).catch(function (err) { busy = false; fail(err); });
        break;
      case 'capply':
        api('apply', { tirage: C.card.tirage }).then(function (r) {
          if (!r.message) { C = null; go('home'); refresh(true); return; }
          C.done = true; C.msg = r.message; render('chance', { top: false }); refresh();
        }).catch(fail);
        break;
      case 'cstart':
        var card = C.card, n = card.nb_questions || 1, labels = [];
        if (card.action === 'questions_tous') {
          var ps = players(), mi = 0;
          ps.forEach(function (j, k) { if (j.moi) mi = k; });
          for (var k = 0; k < ps.length; k++) labels.push(_t('Question pour ') + ps[(mi + k) % ps.length].prenom);
        } else {
          for (var i = 0; i < n; i++) labels.push(n > 1 ? _t('Question ') + (i + 1) + _t(' sur ') + n : '');
        }
        api('apply', { tirage: card.tirage }).catch(function () {});
        Q = { seq: { card: card, total: labels.length, i: 0, labels: labels, results: [] } };
        drawQuestion('chance', labels[0]);
        break;
      case 'tgive': pickPlayer(_t('Céder ') + b.getAttribute('data-n') + ' à…', function (to) { act('titre', { op: 'ceder', possession: id, to: to }, _t('Titre cédé.')); }); break;
    }
  });

  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });

  /* 1.11.0 : pas de zoom (pincer ou toucher deux fois) : sur iPhone, le zoom n'obéit pas toujours au réglage de la page. */
  ['gesturestart', 'gesturechange', 'gestureend'].forEach(function (ev) { document.addEventListener(ev, function (e) { e.preventDefault(); }, { passive: false }); });
  /* Pas de zoom, même sur iPhone (Safari ignore user-scalable=no) : pincer bloqué, zoom remis à 1 s'il arrive quand même. */
  document.addEventListener('touchmove', function (e) { if (e.touches && e.touches.length > 1) e.preventDefault(); }, { passive: false });
  (function () {
    var vv = window.visualViewport, m = document.querySelector('meta[name=viewport]');
    if (!vv || !m) return;
    var base = m.getAttribute('content'), t = null;
    vv.addEventListener('resize', function () {
      if (vv.scale <= 1.01) return;
      clearTimeout(t);
      t = setTimeout(function () { m.setAttribute('content', base + ', minimum-scale=1'); setTimeout(function () { m.setAttribute('content', base); }, 60); }, 120);
    });
  })();

  document.addEventListener('touchmove', function (e) { if (e.touches && e.touches.length > 1) e.preventDefault(); }, { passive: false });
  // Toucher deux fois : bloqué par « touch-action: manipulation » (app.css), sans retarder les touches rapides (Battle).

  /* ------------------------------------------------------------ Démarrage */

  var urlCode = (CFG.code || '').toUpperCase();
  if (urlCode && S.code && urlCode !== S.code) S = {};
  if (S.jeton) enter();
  else if (urlCode) join(urlCode);
  else render('join');
})();
