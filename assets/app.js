/* LogiPoly – appli des joueurs (sans dépendance). */
(function () {
  'use strict';
  var CFG = window.LP_CFG || {};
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
    house: '<path d="M3 10l9-6 9 6v10H3z"/><path d="M8 14h4v4H8zM12 14h4v4h-4zM10 10h4v4h-4z"/>'
  };
  var S = load();
  var D = null;          // dernier état reçu du serveur
  var screen = 'join';
  var Q = null;          // question en cours d'affichage
  var C = null;          // carte Chance en cours d'affichage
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
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), credentials: 'omit', cache: 'no-store'
    }).then(function (r) {
      return r.json().catch(function () { return {}; }).then(function (d) {
        if (!r.ok) { var e = new Error(d.message || 'Erreur réseau'); e.status = r.status; e.code = d.code; throw e; }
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
    toast(e && e.message ? e.message : 'Connexion impossible, réessaie.');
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
    return '<img class="lp-logo-img' + (big ? ' big' : '') + '" src="' + esc(CFG.logo) + '" alt="logiPOLY">';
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
    if (!t.logo) return '';
    return '<span class="lg ' + (cls || '') + (t.type === 'service' ? ' svc' : '') + '"><img src="' + esc(t.logo) + '" alt="" loading="lazy"></span>';
  }

  function viewEnd() {
    var d = D || {}, p = d.partie || {};
    return '<div class="join end"><div class="hero">' + logo(true) + '<span style="color:#C9CDD3">' + esc(p.nom || '') + (p.table ? ' · plateau ' + esc(p.table) : '') + '</span></div>' +
      '<div class="card" style="display:flex;flex-direction:column;gap:12px;text-align:center"><h1 class="disp" style="margin:4px 0 0;font-size:26px;font-weight:800">Partie terminée</h1>' +
      '<p style="margin:0;color:#4A4F57">' + (d.nb ? '<b>' + esc(d.nb) + '</b> question' + (d.nb > 1 ? 's' : '') + ' vue' + (d.nb > 1 ? 's' : '') + ' sur ce plateau. Le PDF les reprend toutes, avec les réponses : garde-le pour réviser.' : 'Aucune question n\'a été tirée sur ce plateau.') + '</p>' +
      (d.pdf ? '<a class="btn yellow full dl" href="' + esc(d.pdf) + '" target="_blank" rel="noopener" download>' + svg('down', '#1B1E22', 20) + ' Télécharger le PDF des questions</a>' : '<p class="muted">Le PDF n\'a pas pu être créé : demande-le à ton enseignant.</p>') +
      '<p class="muted" style="margin:0;font-size:13px">Ton enseignant a aussi ce document. Le lien reste disponible 14 jours.</p>' +
      '<button class="btn full" data-a="leave">Fermer</button></div>' + strip() + '</div>';
  }
  function strip() {
    return '<div class="gstrip" aria-hidden="true">' + ['#591139', '#24BAED', '#E93B7A', '#F17F27', '#E73C2A', '#FEE906', '#08A45A'].map(function (c) { return '<i style="background:' + c + '"></i>'; }).join('') + '</div>';
  }

  function viewJoin(opt) {
    var code = (S.code || CFG.code || '').toUpperCase();
    return '<div class="join"><div class="hero">' + logo(true) + '<p style="margin:0;color:#C9CDD3">Les cartes du jeu sur ton téléphone</p></div>' +
      (opt && opt.error ? '<div class="err" role="alert">' + esc(opt.error) + '</div>' : '') +
      '<form id="f-join" class="card" style="display:flex;flex-direction:column;gap:12px"><label class="field">Code du plateau<input class="code" id="code" maxlength="4" autocomplete="off" autocapitalize="characters" inputmode="text" value="' + esc(code) + '" placeholder="ABCD" required></label>' +
      '<button class="btn dark full" type="submit">Rejoindre le plateau</button><p class="muted" style="margin:0;font-size:13px">Le code est écrit sur la fiche posée sur le plateau. Tu peux aussi scanner son QR code.</p></form></div>';
  }

  function viewRegister(j) {
    var taken = {}; (j.joueurs || []).forEach(function (p) { taken[p.couleur] = p; });
    var full = (j.joueurs || []).length >= j.max;
    var html = '<div class="join"><div class="hero">' + logo(true) + '<b class="disp" style="font-size:20px">' + esc(j.partie.nom) + '</b><span style="color:#C9CDD3">Plateau ' + esc(j.partie.table) + ' · ' + esc(j.partie.code) + '</span></div>';
    if ((j.joueurs || []).length) {
      html += '<div class="card"><p class="sec-title" style="margin:0 0 8px">Déjà sur le plateau</p><div class="list">' + j.joueurs.map(function (p) {
        return '<button class="tline" data-a="reclaim" data-id="' + p.id + '" data-n="' + esc(p.prenom) + '"><span class="bar" style="background:' + esc(p.hex) + '"></span><span class="n">' + esc(p.prenom) + (p.banquier ? ' <span class="bk">banquier</span>' : '') + '</span><span class="r">C\'est moi</span></button>';
      }).join('') + '</div><p class="muted" style="margin:8px 0 0;font-size:12px">Tu as changé de téléphone ? Touche ton prénom pour reprendre ta place.</p></div>';
    }
    if (full) {
      html += '<div class="err">Ce plateau a déjà ' + j.max + ' joueurs.</div>';
    } else {
      html += '<form id="f-reg" class="card" style="display:flex;flex-direction:column;gap:12px"><label class="field">Ton prénom<input id="prenom" maxlength="30" autocomplete="given-name" required></label><div class="field">Couleur de ton pion<div class="colors" role="radiogroup">' +
        j.couleurs.map(function (c) {
          var t = taken[c.key];
          return '<button type="button" class="color" role="radio" aria-checked="false" data-a="color" data-c="' + c.key + '"' + (t ? ' disabled aria-label="' + esc(c.label + ', pris par ' + t.prenom) + '"' : '') + '><i style="background:' + c.hex + '"></i>' + esc(c.label) + '</button>';
        }).join('') + '</div></div>' + ((j.joueurs || []).some(function (p) { return p.banquier; }) ? '' : '<label class="check"><input type="checkbox" id="banquier"><span><b>Je suis le banquier</b><small>Tu vends les titres, tu gères les hypothèques, et tu joues aussi.</small></span></label>') + '<button class="btn dark full" type="submit">Entrer dans la partie</button></form>';
    }
    html += '<button class="linkbtn" data-a="leave">Changer de plateau</button></div>';
    return html;
  }

  /* ------------------------------------------------------------ Accueil */

  function head() {
    var p = (D && D.partie) || {};
    return '<header class="lp-head">' + logo() + '<span class="info">Plateau ' + esc(p.table) + '<br>' + esc(p.code) + '</span><button class="icon-btn" data-a="rules" aria-label="Règles et aide">' + svg('help', '#fff', 24) + '</button></header>';
  }

  function chips() {
    return '<div class="chips">' + players().map(function (j) {
      var note = (j.banquier ? ' <em>· banquier</em>' : '') + (j.quarantaine ? ' <em>· quarantaine</em>' : (j.sauter ? ' <em>· passe son tour</em>' : ''));
      return '<span class="chip' + (j.id === D.tour ? ' now' : '') + (j.actif ? '' : ' off') + '"><i style="background:' + esc(j.hex) + '"></i>' + esc(j.prenom) + (j.moi ? ' (moi)' : '') + note + '</span>';
    }).join('') + '</div>';
  }

  function bands() {
    var h = '', m = me();
    (D.effets || []).forEach(function (e) {
      if (e.type === 'black_friday') h += '<div class="band dark">' + svg('bag', '#FFE500', 18) + '<span>Black Friday chez ' + esc(e.prenom) + ' : frais doublés jusqu\'à son prochain tour</span></div>';
      if (e.type === 'flux_tendu' && e.joueur === m.id) h += '<div class="band info">' + svg('bolt', '#0B5F67', 18) + '<span>Flux tendu : ta prochaine question n\'aura que 30 secondes</span></div>';
    });
    if (m.quarantaine) {
      var txt = m.q_attente ? 'Tu es en Zone quarantaine. À ton prochain tour, réponds juste à une question pour sortir.' : (myTurn() ? 'Tu es en Zone quarantaine : tente ta sortie avec une question.' : 'Tu es en Zone quarantaine : tu tenteras ta sortie à ton tour.');
      h += '<div class="band warn">' + svg('lock', '#7A2236', 18) + '<span>' + txt + ' (tour ' + Math.min(m.quarantaine, m.q_max) + ' sur ' + m.q_max + ')</span></div>';
    }
    if (m.sauter) h += '<div class="band warn">' + svg('skip', '#7A2236', 18) + '<span>Tu passes ton prochain tour.</span></div>';
    (me().main || []).filter(function (c) { return c.active; }).forEach(function (c) {
      h += '<div class="band info">' + svg('bolt', '#0B5F67', 18) + '<span>« ' + esc(c.titre) + ' » activé pour ta prochaine Carte Question</span></div>';
    });
    return h;
  }

  function viewHome() {
    var m = me(), cur = player(D.tour) || {}, mine = myTurn();
    var inQ = m.quarantaine && !m.q_attente;
    var h = head() + '<main class="lp-main">';
    h += '<section class="card"><div class="turn"><span class="pion' + (mine ? ' me' : '') + '" style="background:' + esc(cur.hex || '#ccc') + '"></span><div><small>' + (mine ? 'C\'est ton tour' : 'Tour de jeu') + '</small><b class="disp">' + (mine ? 'À toi, ' + esc(m.prenom) + ' !' : (/^[aeiouyhàâéèêëîïôöûü]/i.test(cur.prenom || '') ? 'Au tour d\'' : 'Au tour de ') + esc(cur.prenom || '…')) + '</b></div></div>' + chips() + '</section>';
    h += bands();
    if (D.en_cours) h += '<button class="btn teal full" data-a="resume">Reprendre ma question en cours</button>';
    if (inQ) {
      h += '<button class="big k" data-a="qq"' + (mine ? '' : ' disabled') + '><span class="ic">' + svg('lock', '#fff', 24) + '</span><span><b>Sortir de quarantaine</b><span>Réponds juste à une question</span></span></button>';
      if (m.peut_payer) h += '<button class="btn yellow full" data-a="qpay">J\'ai payé ' + esc(m.prix_sortie) + ' $ : je sors</button>';
    } else {
      h += '<button class="big q" data-a="question"><span class="ic">?</span><span><b>Carte Question</b><span>Case d\'une entreprise qui a un propriétaire</span></span></button>';
    }
    h += '<button class="big c" data-a="chance"><span class="ic">' + svg('bolt', '#fff', 24) + '</span><span><b>Carte Chance</b><span>Case Chance</span></span></button>';
    if (m.banquier) h += '<button class="big b" data-a="bank"><span class="ic">' + svg('bank', '#1B1E22', 24) + '</span><span><b>Banque</b><span>Vendre un titre, hypothèques</span></span></button>';
    else if (!banker()) h += '<div class="band warn">' + svg('bank', '#7A2236', 18) + '<span>Aucun banquier sur ce plateau. <button class="linkbtn" data-a="setbank">Désigner le banquier</button></span></div>';
    h += '<div class="row2"><button class="btn" data-a="qenter"' + (m.quarantaine ? ' disabled' : '') + '>Quarantaine</button><button class="btn dark" data-a="endturn"' + (mine ? '' : ' disabled') + '>Fin de mon tour</button></div>';

    var codes = m.main || [];
    h += '<p class="sec-title">Mes codes à activer · ' + codes.length + '</p>';
    h += codes.length ? '<div class="codes">' + codes.map(function (c) { return '<button class="code' + (c.active ? ' active' : '') + '" data-a="code" data-id="' + c.main_id + '">' + esc(c.titre) + '</button>'; }).join('') + '</div>' : '<p class="muted" style="margin:0;font-size:13px">Les cartes Chance « à activer » que tu tires restent ici.</p>';

    var tit = m.titres || [];
    h += '<p class="sec-title">Mes titres · ' + tit.length + ' <button class="linkbtn" data-a="titles">Tout voir</button></p>';
    h += tit.length ? '<div class="list">' + tit.map(function (t) {
      return '<button class="tline" data-a="titles"><span class="bar" style="background:' + esc(t.couleur) + '"></span>' + logoTag(t, 'sm') + '<span class="n">' + esc(t.nom) + '</span><span class="r">' + (t.hypothequee ? 'Hypothéquée' : esc(t.frais) + ' $' + (t.complet ? ' ×2' : '')) + '</span></button>';
    }).join('') + '</div>' : '<p class="muted" style="margin:0;font-size:13px">Quand tu achètes une entreprise, le banquier l\'ajoute ici.</p>';

    if ((D.journal || []).length) {
      h += '<p class="sec-title">Sur le plateau</p><div class="journal">' + D.journal.slice(0, 5).map(function (l) { return '<span>• ' + esc(l.texte) + '</span>'; }).join('') + '</div>';
    }
    h += '<div style="display:flex;justify-content:space-between;gap:8px"><button class="linkbtn" data-a="order">Ordre de jeu</button><button class="linkbtn" data-a="quit">Quitter le plateau</button></div>';
    if (m.banquier) h += '<button class="btn ko-line full" data-a="endgame">Terminer la partie</button><p class="muted" style="margin:-4px 0 0;font-size:12px;text-align:center">Réservé au banquier. Crée le PDF de toutes les questions vues, pour toute la table.</p>';
    return h + '</main>';
  }

  /* ------------------------------------------------------------ Question */

  function remaining() {
    if (!Q || !Q.d) return 0;
    var el = Math.floor((Date.now() - Q.at) / 1000) + (Q.d.maintenant - Q.d.debut);
    return Math.max(0, Q.d.chrono - el);
  }
  function ringHtml() {
    var r = remaining(), tot = Math.max(1, Q.d.chrono), c = 2 * Math.PI * 44, f = c * r / tot;
    return '<div class="ring' + (r === 0 ? ' over' : '') + '" id="ring"><svg viewBox="0 0 100 100" width="84" height="84" aria-hidden="true"><circle cx="50" cy="50" r="44" fill="none" stroke="rgba(255,255,255,.2)" stroke-width="9"/><circle class="fg" cx="50" cy="50" r="44" fill="none" stroke="#FFE500" stroke-width="9" stroke-linecap="round" stroke-dasharray="' + f.toFixed(1) + ' ' + c.toFixed(1) + '" transform="rotate(-90 50 50)"/></svg><div class="v"><b>' + r + '</b><span>' + (r ? 'sur ' + tot + ' s' : 'temps écoulé') + '</span></div></div>';
  }
  function startTick() {
    clearInterval(tick);
    tick = setInterval(function () {
      var el = document.getElementById('ring'); if (!el || !Q) { clearInterval(tick); return; }
      var r = remaining(); el.outerHTML = ringHtml();
      if (r === 0) {
        clearInterval(tick); try { navigator.vibrate && navigator.vibrate([200, 100, 200]); } catch (e) {}
        if (Q.d && Q.d.question && Q.d.question.cliquable && !Q.result) choose([]);
      }
    }, 1000);
  }

  function ctxTitle() {
    var ctx = Q.d.contexte;
    if (ctx === 'quarantaine') return 'Sortie de quarantaine';
    if (Q.seq) return Q.seq.card.titre;
    if (ctx === 'seconde') return 'Seconde chance';
    return 'Carte Question';
  }

  function choicesHtml(q) {
    var list = q.choix || [];
    if (!list.length) return '';
    if (!q.cliquable) return '<div class="list">' + list.map(function (c) { return '<div class="choice"><i>' + esc(c.lettre) + '</i><span>' + esc(c.texte) + '</span></div>'; }).join('') + '</div>';
    var res = Q.result, multi = (q.nb_bonnes || 1) > 1, sel = Q.sel || [];
    var h = multi && !res ? '<p class="pick-hint">Plusieurs réponses sont justes : touche-les toutes, puis Valider.</p>' : '';
    h += '<div class="list" role="group" aria-label="Propositions de réponse">' + list.map(function (c) {
      var cls = 'choice pick';
      if (res) {
        var good = (res.bonnes || []).indexOf(c.lettre) >= 0, mine = (res.choisis || []).indexOf(c.lettre) >= 0;
        cls += good ? ' good' : (mine ? ' bad' : ' dim');
        if (mine) cls += ' mine';
      } else if (sel.indexOf(c.lettre) >= 0) cls += ' sel';
      var mark = res ? ((res.bonnes || []).indexOf(c.lettre) >= 0 ? '<b class="mk">Juste</b>' : ((res.choisis || []).indexOf(c.lettre) >= 0 ? '<b class="mk">Ton choix</b>' : '')) : '';
      return '<button type="button" class="' + cls + '" data-a="pick" data-l="' + esc(c.lettre) + '"' + (res ? ' disabled' : '') + (multi && !res ? ' aria-pressed="' + (sel.indexOf(c.lettre) >= 0) + '"' : '') + '><i>' + esc(c.lettre) + '</i><span>' + esc(c.texte) + '</span>' + mark + '</button>';
    }).join('') + '</div>';
    if (multi && !res) h += '<button class="btn dark full" data-a="pickok"' + (sel.length ? '' : ' disabled') + '>Valider ma réponse</button>';
    return h;
  }

  function viewQuestion() {
    var d = Q.d, q = d.question, meta = d.meta || {}, m = me();
    var cls = d.contexte === 'quarantaine' ? ' quar' : (Q.seq ? ' chance' : '');
    var who = meta.label || (Q.seq && Q.seq.total > 1 ? 'Question ' + (Q.seq.i + 1) + ' sur ' + Q.seq.total : m.prenom + ' répond');
    var pills = '';
    if (meta.promo) pills += '<span class="pill">Code promo activé</span>';
    if (meta.heures_sup) pills += '<span class="pill">Heures sup. : chrono doublé</span>';
    if (meta.flux_tendu) pills += '<span class="pill">Flux tendu : 30 s</span>';
    if (meta.proprietaire || Q.owner) pills += '<span class="pill">Le propriétaire répond</span>';
    var h = '<div class="qscreen' + cls + '"><div class="qtop"><button class="icon-btn light" data-a="qback" aria-label="Retour au plateau">' + svg('back', '#fff', 20) + '</button><span class="t">' + esc(ctxTitle()) + '</span><span class="qsp" aria-hidden="true"></span></div>';
    var sub = q.theme && q.theme !== q.module_titre ? q.module_titre : '';
    h += '<div class="qinfo">' + ringHtml() + '<div class="who"><b>' + esc(who) + '</b>' + (sub ? '<span>' + esc(sub) + '</span>' : '') + pills + '</div></div>';
    h += '<div class="sheet"><div class="qhead"><div class="qcode"><small>' + esc(q.module || 'Module') + '</small><b>' + esc(q.repere || q.module || '—') + '</b></div><div class="qtheme"><small>Thème</small><b>' + esc(q.theme || q.module_titre || '') + '</b></div></div>';
    h += '<section class="qbox"><div class="lbl"><span class="dot">' + svg('q', '#fff', 20) + '</span>Question</div><p class="qtext">' + esc(q.texte) + '</p>' +
      (q.contenu ? '<div class="qcontent">' + q.contenu + '</div>' : '') +
      (q.image ? '<img class="qimg" src="' + esc(q.image) + '" alt="Illustration de la question">' : '') +
      choicesHtml(q) + '</section>';

    if (Q.result && q.cliquable && Q.result.explication) {
      h += '<section class="abox"><div class="lbl"><span class="dot">' + svg('bulb', '#fff', 20) + '</span>Explication</div><p class="expl" style="margin:0">' + esc(Q.result.explication) + '</p></section>';
    }
    if (Q.answer) {
      var rep = (Q.answer.reponse || []).length ? Q.answer.reponse.map(esc).join('<br>') : 'Pas de réponse enregistrée : voir la correction dans Sensei.';
      h += '<section class="abox"><div class="lbl"><span class="dot">' + svg('bulb', '#fff', 20) + '</span>Réponse</div><p class="atext">' + rep + '</p>' + (Q.answer.explication ? '<p class="expl">' + esc(Q.answer.explication) + '</p>' : '') + '</section>';
    }
    if (Q.result) {
      h += '<div class="result ' + (Q.result.verdict === 'juste' ? 'ok' : 'ko') + '" role="status">' + esc(Q.result.message) + '</div>';
      if (Q.result.verdict === 'faux' && !Q.seq && d.contexte !== 'quarantaine' && hand('code_seconde_chance').length) {
        h += '<button class="btn yellow full" data-a="usecode" data-id="' + hand('code_seconde_chance')[0].main_id + '">Activer « ' + esc(hand('code_seconde_chance')[0].titre) + ' »</button>';
      }
      h += '<div class="spacer"></div>';
      if (Q.seq && Q.seq.i + 1 < Q.seq.total) h += '<button class="btn dark full" data-a="seqnext">Question suivante</button>';
      else h += '<button class="btn dark full" data-a="qdone">' + (Q.seq ? 'Voir le résultat de la carte' : 'Retour au plateau') + '</button>';
    } else if (Q.answer) {
      h += '<div class="row2"><button class="btn ok" data-a="verdict" data-v="juste">Juste</button><button class="btn ko" data-a="verdict" data-v="faux">Faux</button></div>';
    } else {
      if (!q.cliquable) h += '<button class="btn teal full" data-a="reveal" style="font-weight:700">' + svg('bulb', '#0B5F67', 18) + ' Voir la réponse</button>';
      h += '<div class="spacer"></div>';
      if (d.contexte === 'normal' && !meta.proprietaire && !Q.owner) h += '<button class="btn ghost full" data-a="owner">Le propriétaire répond à ma place</button>';
      if (hand('code_autre_question').length) h += '<button class="btn yellow full" data-a="usecode" data-id="' + hand('code_autre_question')[0].main_id + '">Changer de question (« ' + esc(hand('code_autre_question')[0].titre) + ' »)</button>';
    }
    return h + '</div></div>';
  }

  function seqSummary() {
    var ok = Q.seq.results.filter(function (r) { return r === 'juste'; }).length, n = Q.seq.results.length;
    var labels = Q.seq.labels;
    var lines = Q.seq.results.map(function (r, i) { return '<li>' + esc(labels[i] || ('Question ' + (i + 1))) + ' : <b>' + (r === 'juste' ? 'juste' : 'faux') + '</b></li>'; }).join('');
    return '<h2>' + ok + ' juste' + (ok > 1 ? 's' : '') + ' sur ' + n + '</h2><ul style="margin:0;padding-left:20px;line-height:1.6">' + lines + '</ul><p><b>Rappel de la carte :</b> ' + esc(Q.seq.card.texte) + '</p>';
  }

  /* ------------------------------------------------------------ Chance */

  var TYPE_LABEL = { immediate: 'Chance · Effet immédiat', question: 'Chance · Questions', quarantaine: 'Chance · Quarantaine', code: 'Chance · Code à activer' };

  function viewChance() {
    var c = C.card, code = c.type === 'code';
    var h = '<div class="qscreen chance"><div class="qtop"><button class="icon-btn light" data-a="home" aria-label="Retour au plateau">' + svg('back', '#fff', 20) + '</button><span class="t">Carte Chance</span><span class="qsp" aria-hidden="true"></span></div><div style="height:12px"></div><div class="sheet">';
    h += '<article class="ccard' + (code ? ' keep' : '') + '"><div class="top">' + svg('bolt', code ? '#3D3200' : '#fff', 18) + esc(TYPE_LABEL[c.type] || 'Chance') + '</div><div class="body"><h2>' + esc(c.titre) + '</h2><p>' + esc(c.texte) + '</p></div></article>';
    if (C.msg) h += '<div class="result ok" role="status">' + esc(C.msg) + '</div>';
    h += '<div class="spacer"></div>';
    if (C.done) {
      h += '<button class="btn dark full" data-a="home">Retour au plateau</button>';
    } else if (code) {
      h += '<p class="muted" style="margin:0;font-size:13px">La carte reste dans « Mes codes à activer ». Touche-la au bon moment pour l\'utiliser, ou cède-la à un autre joueur.</p><button class="btn dark full" data-a="home">Garder dans ma main</button>';
    } else if (c.type === 'question') {
      h += '<button class="btn dark full" data-a="cstart">Tirer ' + (c.nb_questions > 1 ? 'les ' + c.nb_questions + ' questions' : 'la question') + '</button>';
    } else if (c.type === 'quarantaine') {
      h += '<button class="btn dark full" data-a="capply">Aller en quarantaine</button>';
    } else if (c.action) {
      h += '<button class="btn dark full" data-a="capply">Appliquer la carte</button>';
    } else {
      h += '<button class="btn dark full" data-a="capply">C\'est fait</button>';
    }
    return h + '</div></div>';
  }

  /* ------------------------------------------------------------ Titres */

  function titleCard(t) {
    var rows = '<div><span>Prix d\'achat</span><b>' + esc(t.prix) + ' $</b></div>';
    if (t.type === 'service') {
      rows += '<div><span>Prestations à encaisser</span><b>' + esc(t.frais) + ' $</b></div>';
      String(t.bareme || '').split(',').forEach(function (v, i) {
        if (v) rows += '<div class="' + (i + 1 === t.groupe_possedes ? 'cur' : 'sub') + '"><span>' + (i + 1) + ' service' + (i ? 's' : '') + ' possédé' + (i ? 's' : '') + '</span><b>' + esc(v) + ' $</b></div>';
      });
    } else {
      rows += '<div><span>Prestations en cas de mauvaise réponse</span><b>' + esc(t.frais_base) + ' $</b></div><div><span>Groupe complet</span><b>' + esc(t.frais_base * 2) + ' $</b></div>';
      rows += '<div><span>Valeur hypothécaire</span><b>' + esc(t.hypotheque) + ' $</b></div>';
    }
    var state = t.hypothequee ? '<span class="tag">Hypothéquée : aucun frais</span>' : (t.complet ? '<span class="tag ok">Groupe complet : frais doublés</span>' : '');
    var prog = '';
    if (t.type !== 'service' && t.groupe_total > 1) {
      prog = '<div class="progress" style="grid-template-columns:repeat(' + t.groupe_total + ',1fr)" aria-label="' + t.groupe_possedes + ' sur ' + t.groupe_total + ' du groupe">';
      var on = ink(t.couleur) === '#fff' ? 'rgba(255,255,255,.95)' : 'rgba(27,30,34,.85)', off = ink(t.couleur) === '#fff' ? 'rgba(255,255,255,.3)' : 'rgba(27,30,34,.2)';
      for (var i = 0; i < t.groupe_total; i++) prog += '<span style="background:' + (i < t.groupe_possedes ? on : off) + '"></span>';
      prog += '</div>';
    }
    return '<article class="title-card"><div class="top" style="background:' + esc(t.couleur) + ';color:' + ink(t.couleur) + '"><small>' + (t.type === 'service' ? 'Service complémentaire' : 'Titre de propriété' + (t.groupe ? ' · ' + esc(t.groupe) : '')) + '</small><b>' + esc(t.nom) + '</b>' + prog + '</div>' + (t.logo ? '<div class="tlogo' + (t.type === 'service' ? ' svc' : '') + '"><img src="' + esc(t.logo) + '" alt=""></div>' : '') +
      '<div class="rows">' + rows + '</div>' + (state ? '<div style="padding:0 16px 10px">' + state + '</div>' : '') +
      '<div class="acts one"><button class="btn dark" data-a="tgive" data-id="' + t.possession + '" data-n="' + esc(t.nom) + '">Céder à un joueur</button></div>' + (t.type === 'service' ? '' : '<p class="muted hint">Hypothéquer ou lever l\'hypothèque : va voir le banquier.</p>') + '</div></article>';
  }

  function viewTitles() {
    var m = me(), tit = m.titres || [];
    var h = '<div class="qscreen quar"><div class="qtop"><button class="icon-btn light" data-a="home" aria-label="Retour au plateau">' + svg('back', '#fff', 20) + '</button><span class="t">Mes titres de propriété</span><span class="qsp" aria-hidden="true"></span></div><div style="height:12px"></div><div class="sheet">';
    var bq = banker();
    h += '<div class="band info">' + svg('bank', '#0B5F67', 18) + '<span>' + (m.banquier ? 'Tu es le banquier : tes propres achats se font aussi dans « Banque ».' : 'Le banquier' + (bq ? ' (' + esc(bq.prenom) + ')' : '') + ' ajoute ici les entreprises que tu achètes.') + '</span></div>';
    h += tit.length ? tit.map(titleCard).join('') : '<p class="muted" style="margin:0">Aucun titre pour l\'instant.</p>';
    var others = (D.plateau || []).filter(function (o) { return o.joueur !== m.id; });
    if (others.length) {
      h += '<p class="sec-title">Chez les autres joueurs</p><div class="list">' + others.map(function (o) {
        return '<div class="tline"><span class="bar" style="background:' + esc(o.couleur) + '"></span>' + logoTag(o, 'sm') + '<span class="n">' + esc(o.nom) + '</span><span class="r">' + esc(o.prenom) + (o.hypothequee ? ' · hypothéquée' : '') + '</span></div>';
      }).join('') + '</div>';
    }
    return h + '</div></div>';
  }

  /* ------------------------------------------------------------ Feuilles */

  function modal(html) {
    closeModal();
    var m = document.createElement('div'); m.className = 'modal'; m.setAttribute('role', 'dialog'); m.setAttribute('aria-modal', 'true');
    m.innerHTML = '<div class="box">' + html + '</div>';
    m.addEventListener('click', function (e) { if (e.target === m) closeModal(); });
    document.body.appendChild(m);
    var f = m.querySelector('button, input'); if (f) f.focus();
    return m;
  }
  function closeModal() { var m = document.querySelector('.modal'); if (m) m.remove(); }

  function pickPlayer(title, cb) {
    var list = players().filter(function (j) { return !j.moi; });
    if (!list.length) { toast('Aucun autre joueur sur le plateau.'); return; }
    var m = modal('<h2>' + esc(title) + '</h2><div class="list">' + list.map(function (j) {
      return '<button class="tline" data-p="' + j.id + '"><span class="bar" style="background:' + esc(j.hex) + '"></span><span class="n">' + esc(j.prenom) + '</span></button>';
    }).join('') + '</div><button class="btn full" data-close>Annuler</button>');
    m.addEventListener('click', function (e) {
      var b = e.target.closest('[data-p]'); if (b) { closeModal(); cb(parseInt(b.getAttribute('data-p'), 10)); }
      if (e.target.closest('[data-close]')) closeModal();
    });
  }

  function codeSheet(c) {
    var how = {
      code_promo: 'Active-la avant de tirer une Carte Question sur l\'entreprise d\'un concurrent.',
      code_heures_sup: 'Active-la avant de tirer une Carte Question : le chrono sera doublé.',
      code_autre_question: 'Elle s\'utilise pendant une Carte Question, avant de répondre : un bouton apparaît alors sous la question.',
      code_seconde_chance: 'Elle s\'utilise juste après une mauvaise réponse : un bouton apparaît alors sous le résultat.',
      code_sortie_quarantaine: 'Active-la quand tu es en Zone quarantaine pour sortir sans répondre.'
    }[c.action] || 'Active-la au bon moment et montre-la aux autres joueurs.';
    var canUse = !c.active && c.action !== 'code_autre_question' && c.action !== 'code_seconde_chance' && (c.action !== 'code_sortie_quarantaine' || me().quarantaine);
    var m = modal('<article class="ccard keep"><div class="top">' + svg('bolt', '#3D3200', 18) + 'Code à activer</div><div class="body"><h2>' + esc(c.titre) + '</h2><p>' + esc(c.texte) + '</p></div></article><p class="muted" style="font-size:13px">' + esc(how) + '</p>' +
      (c.active ? '<p><b>Activée :</b> elle s\'appliquera à ta prochaine Carte Question.</p><button class="btn full" data-x="annuler">Désactiver</button>' : '') +
      (canUse ? '<button class="btn dark full" data-x="activer">Activer</button>' : '') +
      (c.active ? '' : '<button class="btn full" data-x="ceder">Céder à un joueur</button>') + '<button class="btn ghost full" data-close>Fermer</button>');
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var x = e.target.closest('[data-x]'); if (!x) return;
      var op = x.getAttribute('data-x');
      if (op === 'ceder') { closeModal(); pickPlayer('Céder « ' + c.titre + ' » à…', function (to) { act('code', { op: 'ceder', main: c.main_id, to: to }); }); return; }
      closeModal(); act('code', { op: op, main: c.main_id });
    });
  }

  function groupsOf(list) {
    var groups = {}, order = [];
    list.forEach(function (t) { var g = t.type === 'service' ? 'Services complémentaires' : (t.groupe || 'Entreprises'); if (!groups[g]) { groups[g] = []; order.push(g); } groups[g].push(t); });
    return order.map(function (g) { return { nom: g, items: groups[g] }; });
  }

  function viewBank() {
    var free = (D.catalogue || []).filter(function (t) { return t.libre; });
    var sold = D.plateau || [];
    var h = '<div class="qscreen bank"><div class="qtop"><button class="icon-btn" data-a="home" aria-label="Retour au plateau">' + svg('back', '#1B1E22', 20) + '</button><span class="t">Banque</span><span class="qsp" aria-hidden="true"></span></div><div style="height:12px"></div><div class="sheet">';
    h += '<div class="band dark">' + svg('bank', '#FFE500', 18) + '<span>Garde l\'argent de la banque séparé de ta fortune personnelle.</span></div>';
    h += '<button class="btn dark full" data-a="sell"' + (free.length ? '' : ' disabled') + '>' + svg('plus', '#FFE500', 18) + ' Vendre un titre · ' + free.length + ' libre' + (free.length > 1 ? 's' : '') + '</button>';
    h += '<p class="muted" style="margin:0;font-size:13px">Le joueur refuse d\'acheter ? Mets l\'entreprise aux enchères, puis vends-la au gagnant pour le montant de son enchère.</p>';
    h += '<p class="sec-title">Titres vendus · ' + sold.length + '</p>';
    if (!sold.length) h += '<p class="muted" style="margin:0">Aucun titre vendu pour l\'instant.</p>';
    players().forEach(function (j) {
      var mine = sold.filter(function (o) { return o.joueur === j.id; });
      if (!mine.length) return;
      h += '<p class="sub-title"><i style="background:' + esc(j.hex) + '"></i>' + esc(j.prenom) + (j.moi ? ' (moi)' : '') + '</p><div class="list">' + mine.map(function (o) {
        return '<button class="tline" data-a="banktitle" data-id="' + o.possession + '"><span class="bar" style="background:' + esc(o.couleur) + '"></span>' + logoTag(o, 'sm') + '<span class="n">' + esc(o.nom) + '</span><span class="r">' + (o.hypothequee ? '<span class="tag">Hypothéquée</span>' : (o.type === 'service' ? 'Service' : 'Hyp. ' + esc(o.valeur) + ' $')) + '</span></button>';
      }).join('') + '</div>';
    });
    return h + '</div></div>';
  }

  function sellSheet() {
    var free = (D.catalogue || []).filter(function (t) { return t.libre; });
    var html = '<h2>Quel titre vends-tu ?</h2>';
    groupsOf(free).forEach(function (g) {
      html += '<p class="sec-title">' + esc(g.nom) + '</p><div class="list">' + g.items.map(function (t) {
        return '<button class="tline" data-t="' + t.id + '"><span class="bar" style="background:' + esc(t.couleur) + '"></span>' + logoTag(t, 'sm') + '<span class="n">' + esc(t.nom) + '</span><span class="r">' + (t.prix ? esc(t.prix) + ' $' : '') + '</span></button>';
      }).join('') + '</div>';
    });
    var m = modal(html + '<button class="btn full" data-close>Annuler</button>');
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var b = e.target.closest('[data-t]'); if (!b) return;
      var id = parseInt(b.getAttribute('data-t'), 10);
      sellTo(free.filter(function (t) { return t.id === id; })[0]);
    });
  }

  function sellTo(t) {
    var cur = D.tour;
    var m = modal('<h2>Vendre ' + esc(t.nom) + '</h2><p class="muted" style="margin:0;font-size:13px">Prix d\'achat : <b>' + esc(t.prix) + ' $</b> (ou le montant de l\'enchère). À quel joueur ?</p><div class="list">' + players().map(function (j) {
      return '<button class="tline" data-p="' + j.id + '"><span class="bar" style="background:' + esc(j.hex) + '"></span><span class="n">' + esc(j.prenom) + (j.moi ? ' (moi)' : '') + '</span><span class="r">' + (j.id === cur ? 'joue maintenant' : '') + '</span></button>';
    }).join('') + '</div><button class="btn full" data-close>Annuler</button>');
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var b = e.target.closest('[data-p]'); if (!b) return;
      closeModal(); act('titre', { op: 'vendre', titre: t.id, to: parseInt(b.getAttribute('data-p'), 10) });
    });
  }

  function bankTitleSheet(pid) {
    var o = (D.plateau || []).filter(function (x) { return x.possession === pid; })[0]; if (!o) return;
    var fd = me().frais_dossier || 0, svc = o.type === 'service';
    var html = '<h2>' + esc(o.nom) + '</h2><p class="muted" style="margin:0;font-size:13px">Propriétaire : <b>' + esc(o.prenom) + '</b>' + (svc ? '' : ' · valeur hypothécaire ' + esc(o.valeur) + ' $') + '</p>';
    if (!svc && !o.hypothequee) html += '<button class="btn dark full" data-x="hypothequer">Hypothéquer<small>La banque verse ' + esc(o.valeur) + ' $ à ' + esc(o.prenom) + '</small></button>';
    if (o.hypothequee) html += '<button class="btn dark full" data-x="lever">Lever l\'hypothèque<small>' + esc(o.prenom) + ' verse ' + esc(o.valeur + fd) + ' $ (' + esc(o.valeur) + ' $ + ' + esc(fd) + ' $ de frais)</small></button>';
    html += '<button class="btn ko full" data-x="reprendre">Reprendre le titre<small>Faillite ou erreur de saisie</small></button><button class="btn ghost full" data-close>Fermer</button>';
    var m = modal(html);
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var x = e.target.closest('[data-x]'); if (!x) return;
      var op = x.getAttribute('data-x');
      if (op === 'reprendre') {
        var c = modal('<h2>Reprendre ' + esc(o.nom) + ' ?</h2><p>Le titre quitte ' + esc(o.prenom) + ' et redevient libre à la vente.</p><button class="btn ko full" data-x="ok">Reprendre</button><button class="btn full" data-close>Annuler</button>');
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
    var m = modal('<h2>Terminer la partie ?</h2><p>Le jeu s\'arrête pour <b>tous les joueurs de ce plateau</b>. Plus personne ne pourra tirer de carte.</p><p class="muted" style="margin:0;font-size:13px">Le PDF de toutes les questions vues, avec les réponses, sera créé pour toute la table et pour l\'enseignant.</p><button class="btn ko full" data-x="next">Continuer</button><button class="btn full" data-close>Annuler</button>');
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      if (!e.target.closest('[data-x]')) return;
      closeModal();
      var c = modal('<h2>Vraiment terminer ?</h2><p>Cette action <b>ne peut pas être annulée</b>.</p><button class="btn ko full" data-x="ok">Oui, terminer la partie</button><button class="btn full" data-close>Non, on continue</button>');
      c.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-close]')) { closeModal(); return; }
        if (ev.target.closest('[data-x]')) { closeModal(); act('terminer', { confirmation: 'TERMINER' }); }
      });
    });
  }

  function bankerSheet() {
    var bq = banker();
    var m = modal('<h2>Qui est le banquier ?</h2><p class="muted" style="margin:0;font-size:13px">Le banquier vend les titres et gère les hypothèques sur son téléphone. Il joue aussi.</p><div class="list">' + players().map(function (j) {
      return '<button class="tline" data-p="' + j.id + '"><span class="bar" style="background:' + esc(j.hex) + '"></span><span class="n">' + esc(j.prenom) + (j.moi ? ' (moi)' : '') + '</span><span class="r">' + (bq && bq.id === j.id ? 'banquier' : '') + '</span></button>';
    }).join('') + '</div><button class="btn full" data-close>Annuler</button>');
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      var b = e.target.closest('[data-p]'); if (!b) return;
      closeModal(); act('tour', { op: 'banquier', joueur: parseInt(b.getAttribute('data-p'), 10) });
    });
  }

  function orderSheet() {
    var list = players();
    var m = modal('<h2>Ordre de jeu</h2><p class="muted" style="font-size:13px">Touche le joueur qui doit jouer maintenant, si l\'appli s\'est décalée par rapport au plateau.</p><div class="list">' + list.map(function (j) {
      return '<button class="tline" data-p="' + j.id + '"><span class="bar" style="background:' + esc(j.hex) + '"></span><span class="n">' + esc(j.ordre) + '. ' + esc(j.prenom) + '</span><span class="r">' + (j.id === D.tour ? 'joue maintenant' : '') + '</span></button>';
    }).join('') + '</div><p class="sec-title">Banquier</p><div class="list"><button class="tline" data-a="setbank"><span class="bar" style="background:#FFE500"></span><span class="n">' + (banker() ? esc(banker().prenom) : 'Aucun') + '</span><span class="r">Changer</span></button></div><button class="btn full" data-close>Fermer</button>');
    m.addEventListener('click', function (e) {
      if (e.target.closest('[data-close]')) { closeModal(); return; }
      if (e.target.closest('[data-a="setbank"]')) { closeModal(); bankerSheet(); return; }
      var b = e.target.closest('[data-p]'); if (!b) return;
      closeModal(); act('tour', { op: 'choisir', joueur: parseInt(b.getAttribute('data-p'), 10) });
    });
  }

  function rulesSheet() {
    var m = modal('<h2>Règles et aide</h2><a class="btn full dl" href="' + esc(CFG.livret) + '" target="_blank" rel="noopener">' + svg('down', '#23272D', 18) + ' Livret de règles complet (PDF)</a><div class="rules">' +
      '<h3>À ton tour</h3><ul><li>Lance les dés et avance ton pion sur le plateau.</li><li>Entreprise libre : achète-la au banquier. Il l\'ajoute dans « Mes titres » et te donne la carte. Si tu refuses, elle part aux enchères.</li><li>Entreprise d\'un concurrent : touche <b>Carte Question</b>. Bonne réponse : tu ne paies rien. Mauvaise : tu paies les frais du titre.</li><li>Le propriétaire peut répondre à ta place : touche « Le propriétaire répond » et passe-lui ton téléphone. S\'il a juste, tu paies les frais ; s\'il se trompe, il te verse 100 $.</li><li>Case Chance : touche <b>Carte Chance</b>.</li><li>Termine avec <b>Fin de mon tour</b>.</li></ul>' +
      '<h3>Banquier</h3><ul><li>Un joueur est aussi le banquier. Il vend les titres, verse l\'argent des hypothèques et encaisse leur levée (valeur hypothécaire + ' + esc(me().frais_dossier || 50) + ' $ de frais de dossier).</li><li>Il garde l\'argent de la banque séparé du sien.</li><li>Entre joueurs, vous pouvez vous céder un titre vous-mêmes.</li><li>À la fin, le banquier touche « Terminer la partie » et confirme deux fois : chacun peut alors télécharger le PDF de toutes les questions vues, avec les réponses.</li></ul>' +
      '<h3>Chrono et réponses</h3><ul><li>60 secondes, ou 120 secondes pour les questions de maths et de calcul.</li><li>Si les propositions s\'affichent, touche ta réponse : l\'appli dit tout de suite si c\'est juste. Sans réponse à la fin du chrono, c\'est faux.</li><li>Sinon, réponds à voix haute, puis touche « Voir la réponse » : la table valide Juste ou Faux.</li></ul>' +
      '<h3>Zone quarantaine</h3><ul><li>Touche <b>Quarantaine</b> quand tu y arrives. À ton tour suivant, réponds juste à une question pour sortir.</li><li>Après 2 échecs, tu peux payer 200 $. La quarantaine dure 3 tours au maximum.</li></ul>' +
      '<h3>Codes à activer</h3><ul><li>Certaines cartes Chance restent dans ton téléphone. Touche-les au bon moment pour les activer, ou cède-les à un autre joueur.</li></ul>' +
      '<h3>Groupe complet</h3><ul><li>Tu possèdes toutes les entreprises d\'une couleur : tu encaisses le double des frais sur chacune.</li></ul></div><button class="btn dark full" data-close>Fermer</button>');
    m.addEventListener('click', function (e) { if (e.target.closest('[data-close]')) closeModal(); });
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
    else if (name === 'end') html = viewEnd();
    root.innerHTML = html;
    if (name === 'question') startTick();
    if (opt && opt.top !== false) window.scrollTo(0, 0);
  }
  function go(name) { render(name, { top: true }); }

  function refresh(force) {
    if (!S.jeton) return Promise.resolve();
    return api('state').then(function (d) {
      D = d;
      if (d.fin) { stopPoll(); closeModal(); if (screen !== 'end') go('end'); return; }
      var sig = JSON.stringify([d.joueurs, d.tour, d.effets, d.moi, d.journal && d.journal[0], d.plateau]);
      if (lastTour !== null && d.tour !== lastTour && d.tour === d.moi.id) {
        toast('C\'est à toi de jouer !');
        try { if (navigator.vibrate) navigator.vibrate([120, 80, 120]); } catch (e) {}
        document.body.classList.add('myturn'); setTimeout(function () { document.body.classList.remove('myturn'); }, 1600);
      }
      lastTour = d.tour;
      document.title = (d.tour === d.moi.id ? '● À toi · ' : '') + 'LogiPoly';
      var ids = (d.moi.titres || []).map(function (t) { return t.possession; });
      if (myTitles) {
        (d.moi.titres || []).forEach(function (t) { if (myTitles.indexOf(t.possession) < 0 && !d.moi.banquier) toast('Nouveau titre : ' + t.nom); });
      }
      myTitles = ids;
      if ((screen === 'home' || screen === 'titles' || screen === 'bank') && !document.querySelector('.modal') && (force || sig !== lastSig)) {
        var y = window.scrollY; render(screen, { top: false }); window.scrollTo(0, y);
      }
      lastSig = sig;
    }).catch(fail);
  }
  function startPoll() { stopPoll(); poll = setInterval(function () { if (document.visibilityState === 'visible') refresh(); }, 3000); }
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
      startPoll();
      if (D.en_cours) { Q = { d: D.en_cours, at: Date.now() }; render('question'); } else go('home');
    });
  }

  function join(code) {
    code = String(code || '').toUpperCase().replace(/[^A-Z]/g, '');
    return api('join', { code: code }).then(function (j) {
      if (j.redirect) { location.href = j.redirect; return; }
      S = { code: code }; save();
      render('register', j);
    }).catch(function (e) { render('join', { error: e.message }); });
  }

  /* ---------- Tirages ---------- */

  function drawQuestion(ctx, label) {
    if (busy) return; busy = true;
    api('question', { contexte: ctx || 'normal', label: label || '' }).then(function (d) {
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
    if (e.target.id === 'f-reg') {
      var sel = root.querySelector('.color.sel');
      var prenom = document.getElementById('prenom').value.trim();
      if (!prenom) { toast('Écris ton prénom.'); return; }
      if (!sel) { toast('Choisis la couleur de ton pion.'); return; }
      var bk = document.getElementById('banquier');
      api('register', { code: S.code, prenom: prenom, couleur: sel.getAttribute('data-c'), banquier: !!(bk && bk.checked) }).then(function (r) {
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
        var mm = modal('<h2>Tu es ' + esc(b.getAttribute('data-n')) + ' ?</h2><p>Ce téléphone reprend sa place sur le plateau. L\'ancien téléphone sera déconnecté.</p><button class="btn dark full" data-x="ok">Oui, c\'est moi</button><button class="btn full" data-close>Annuler</button>');
        mm.addEventListener('click', function (ev) {
          if (ev.target.closest('[data-close]')) { closeModal(); return; }
          if (!ev.target.closest('[data-x]')) return;
          closeModal();
          api('reclaim', { code: S.code, joueur: id }).then(function (r) { S.jeton = r.jeton; save(); enter(); }).catch(fail);
        });
        break;
      case 'leave': S = {}; save(); render('join'); break;
      case 'rules': rulesSheet(); break;
      case 'home': C = null; Q = null; go('home'); refresh(true); break;
      case 'titles': go('titles'); break;
      case 'bank': go('bank'); break;
      case 'sell': sellSheet(); break;
      case 'banktitle': bankTitleSheet(id); break;
      case 'setbank': bankerSheet(); break;
      case 'endgame': endGame(); break;
      case 'order': orderSheet(); break;
      case 'question': Q = null; drawQuestion('normal'); break;
      case 'resume': Q = { d: D.en_cours, at: Date.now() }; render('question'); break;
      case 'qq': Q = null; drawQuestion('quarantaine'); break;
      case 'qpay': act('quarantaine', { op: 'payer' }); break;
      case 'qenter':
        var qm = modal('<h2>Zone quarantaine</h2><p>Tu arrives en Zone quarantaine ? À ton prochain tour, tu devras répondre juste à une question pour sortir.</p><button class="btn dark full" data-x="ok">Oui, je vais en quarantaine</button><button class="btn full" data-close>Annuler</button>');
        qm.addEventListener('click', function (ev) {
          if (ev.target.closest('[data-close]')) { closeModal(); return; }
          if (ev.target.closest('[data-x]')) { closeModal(); act('quarantaine', { op: 'entrer' }); }
        });
        break;
      case 'endturn': act('tour', { op: 'fin' }); break;
      case 'quit':
        var xm = modal('<h2>Quitter le plateau ?</h2><p>Tes titres et tes cartes en main seront retirés de la partie.</p><button class="btn ko full" data-x="ok">Quitter</button><button class="btn full" data-close>Annuler</button>');
        xm.addEventListener('click', function (ev) {
          if (ev.target.closest('[data-close]')) { closeModal(); return; }
          if (ev.target.closest('[data-x]')) { closeModal(); api('quitter').then(function () { var c = S.code; S = { code: c }; save(); stopPoll(); join(c); }).catch(fail); }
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
        api('owner', { tirage: Q.d.tirage }).then(function () { Q.owner = true; render('question', { top: false }); toast('Passe ton téléphone au propriétaire.'); }).catch(fail); break;
      case 'verdict': verdict(b.getAttribute('data-v')); break;
      case 'seqnext':
        Q.seq.i++; var s = Q.seq; Q = { seq: s }; drawQuestion('chance', seqLabel(s.i)); break;
      case 'qdone':
        if (Q.seq) {
          var sm = modal(seqSummary() + '<button class="btn dark full" data-close>Retour au plateau</button>');
          sm.addEventListener('click', function (ev) { if (ev.target.closest('[data-close]')) { closeModal(); Q = null; go('home'); refresh(true); } });
        } else { Q = null; go('home'); refresh(true); }
        break;
      case 'chance':
        if (busy) return; busy = true;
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
          for (var k = 0; k < ps.length; k++) labels.push('Question pour ' + ps[(mi + k) % ps.length].prenom);
        } else {
          for (var i = 0; i < n; i++) labels.push(n > 1 ? 'Question ' + (i + 1) + ' sur ' + n : '');
        }
        api('apply', { tirage: card.tirage }).catch(function () {});
        Q = { seq: { card: card, total: labels.length, i: 0, labels: labels, results: [] } };
        drawQuestion('chance', labels[0]);
        break;
      case 'tgive': pickPlayer('Céder ' + b.getAttribute('data-n') + ' à…', function (to) { act('titre', { op: 'ceder', possession: id, to: to }, 'Titre cédé.'); }); break;
    }
  });

  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });

  /* ------------------------------------------------------------ Démarrage */

  var urlCode = (CFG.code || '').toUpperCase();
  if (urlCode && S.code && urlCode !== S.code) S = {};
  if (S.jeton) enter();
  else if (urlCode) join(urlCode);
  else render('join');
})();
