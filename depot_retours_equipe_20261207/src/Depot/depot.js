/* LA PAGE DE DÉPÔT SEULE — ses fenêtres : aide, signalements, « Signaler une erreur », choix du dossier OneDrive (référent). Rien n'ouvre une autre page. */
(function () {
  'use strict';
  var corps = document.querySelector('main.dp-corps');
  var jeton = corps ? corps.getAttribute('data-jeton') : '';

  function echapper(s) {
    return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; });
  }
  function envoyer(url, champs) {
    var fd = new FormData();
    fd.append('csrf', jeton);
    Object.keys(champs).forEach(function (k) { fd.append(k, champs[k]); });
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { throw new Error('Le serveur a refusé la demande (HTTP ' + r.status + ').'); }); })
      .then(function (j) { if (j.erreur) { throw new Error(j.erreur); } return j; });
  }
  function fenetre(titre, html) {
    var f = document.createElement('div');
    f.className = 'pgv-fond';
    f.innerHTML = '<div class="pgv-modal pgt-modal" role="dialog" aria-modal="true"><div class="pgv-tete"><strong>' + echapper(titre)
      + '</strong><button type="button" class="pg-voir" data-jeter>Fermer</button></div><div class="pgt-corps">' + html + '</div></div>';
    document.body.appendChild(f);
    return f;
  }

  /* LE CHOIX DU DOSSIER, DANS LE PANNEAU DE DROITE (jamais de fenêtre pour le OneDrive) : le dossier qui ressemble au nom, un filtre, la liste. */
  function choixDansLePanneau(zoneC) {
    if (zoneC._pret) { return; }
    zoneC._pret = true;
    var compte = zoneC.getAttribute('data-compte');
    var pile = [];
    var charger = function (dossier, nomDossier) {
      zoneC.innerHTML = '<p class="pg-note">Chargement…</p>';
      fetch('/depot/drive?compte=' + encodeURIComponent(compte) + '&a=choisir' + (dossier ? '&d=' + encodeURIComponent(dossier) : ''), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (d.erreur) { throw new Error(d.erreur); }
          var h = '';
          if (!dossier && d.candidats && d.candidats.length) {
            h += '<div class="dp-candidats"><b>' + (d.candidats[0].proche ? 'Aucun dossier à ce nom exact. Dossiers qui s’en rapprochent' : 'Dossiers à ce nom') + ' (' + d.candidats.length + ') — à vérifier :</b>'
              + d.candidats.map(function (c) { return '<button type="button" class="pg-voir" data-entrer="' + echapper(c.id) + '" data-nom="' + echapper(c.nom) + '">▸ ' + echapper(c.nom) + ' <small>' + echapper(c.ou ? c.ou : 'actifs') + '</small></button>'; }).join('') + '</div>';
          } else if (d.propose && !dossier) {
            h += '<p class="notice">Dossier qui ressemble au nom : <button type="button" class="pg-voir" data-entrer="' + echapper(d.propose.id) + '" data-nom="' + echapper(d.propose.nom) + '">' + echapper(d.propose.nom) + '</button> — à vérifier.</p>';
          }
          if (dossier) {
            h += '<p><b>' + echapper(nomDossier) + '</b> <button type="button" class="dp-ok" data-confirmer="' + echapper(d.dossier) + '">C’est son dossier</button> '
               + '<button type="button" class="pg-voir" data-retour>Retour</button></p><div class="pg-res" role="status"></div>';
          }
          h += '<input type="search" class="dp-filtre" placeholder="Filtrer les dossiers…" aria-label="Filtrer les dossiers">';
          h += d.lignes.map(function (l) { return '<div class="pg-dl dos" data-entrer="' + echapper(l.id) + '" data-nom="' + echapper(l.nom) + '"><span class="pg-dn">▸ ' + echapper(l.nom) + '</span></div>'; }).join('') || '<p class="pg-note">Aucun sous-dossier.</p>';
          zoneC.innerHTML = h;
        })
        .catch(function (err) { zoneC.innerHTML = '<p class="pg-note ko">' + echapper(err.message) + '</p>'; });
    };
    zoneC.addEventListener('input', function (ev) {
      if (!ev.target.classList.contains('dp-filtre')) { return; }
      var q = ev.target.value.toLowerCase();
      [].forEach.call(zoneC.querySelectorAll('.pg-dl'), function (l) { l.hidden = l.getAttribute('data-nom').toLowerCase().indexOf(q) < 0; });
    });
    zoneC.addEventListener('click', function (ev) {
      var en = ev.target.closest('[data-entrer]'), co = ev.target.closest('[data-confirmer]'), re = ev.target.closest('[data-retour]');
      if (en) { pile.push({ id: en.getAttribute('data-entrer'), nom: en.getAttribute('data-nom') }); charger(pile[pile.length - 1].id, pile[pile.length - 1].nom); return; }
      if (re) { pile.pop(); var p = pile[pile.length - 1]; charger(p ? p.id : '', p ? p.nom : ''); return; }
      if (co) {
        co.disabled = true;
        envoyer('/depot/dossier/confirmer', { compte: compte, dossier: co.getAttribute('data-confirmer') })
          .then(function () { window.location.reload(); })
          .catch(function (err) { co.disabled = false; var r = zoneC.querySelector('.pg-res'); r.className = 'pg-res ko'; r.textContent = err.message; });
      }
    });
    charger('', '');
  }
  var aChoisir = document.querySelector('.dp-choix[data-auto]');
  if (aChoisir) { choixDansLePanneau(aChoisir); }

  /* LA RECHERCHE DU DOSSIER, APRÈS L'AFFICHAGE : trouvé, on dit d'où il vient ; pas trouvé, le référent le choisit ici même. */
  document.addEventListener('pgd-dossier', function (ev) {
    var d = ev.detail, origine = document.querySelector('.dp-origine'), echec = document.querySelector('.dp-introuvable');
    var zone = document.querySelector('.dp-choix');
    if (d.introuvable) {
      var liste = document.getElementById('pgd');
      if (echec) { echec.hidden = false; }
      if (liste) { liste.hidden = true; }
      if (zone) { zone.hidden = false; choixDansLePanneau(zone); }
      return;
    }
    if (!origine) { return; }
    origine.textContent = d.auto ? 'Dossier ouvert d’après le nom du propriétaire : vérifiez que c’est le bon. ' : 'Dossier choisi par ' + d.par + '. ';
    if (zone) {
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'pg-voir dp-choisir'; b.textContent = 'Changer de dossier';
      origine.appendChild(b);
    }
    origine.hidden = false;
  });

  /* LE COMMENTAIRE DU PROPRIÉTAIRE : un champ, un bouton ; rien ne part sans le clic, et quitter la page avec un texte non enregistré se confirme. */
  (function () {
    var bloc = document.querySelector('.dp-com');
    if (!bloc) { return; }
    var zone = bloc.querySelector('textarea'), ok = bloc.querySelector('.dp-com-ok'), etat = bloc.querySelector('.dp-com-etat'), mention = bloc.querySelector('.dp-com-mention');
    var enregistre = zone.value;
    var dire = function (classe, texte) { etat.className = 'dp-com-etat ' + classe; etat.textContent = texte; };
    var modifie = function () { return zone.value !== enregistre; };
    zone.addEventListener('input', function () { ok.disabled = !modifie(); dire('', modifie() ? 'Non enregistré.' : ''); });
    window.addEventListener('beforeunload', function (e) { if (modifie()) { e.preventDefault(); e.returnValue = ''; } });
    ok.addEventListener('click', function () {
      var envoye = zone.value, fd = new FormData();
      fd.append('csrf', jeton);
      fd.append('compte', corps.getAttribute('data-compte'));
      fd.append('texte', envoye);
      fd.append('version', bloc.getAttribute('data-version'));
      ok.disabled = true;
      dire('', 'Enregistrement…');
      fetch('/depot/commentaire', { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json().catch(function () { throw new Error('Le serveur a refusé la demande (HTTP ' + r.status + ').'); }); })
        .then(function (j) {
          if (j.erreur) { throw new Error(j.erreur); }
          bloc.setAttribute('data-version', j.version);
          mention.textContent = j.mention;
          if (j.conflit) {
            /* quelqu'un a écrit entre-temps : les DEUX textes sont à l'écran, la personne décide ; un second clic enregistre le sien */
            enregistre = j.texte;
            ok.disabled = !modifie();
            dire('ko', 'Rien n’a été enregistré : le commentaire a changé entre-temps. Voici le texte enregistré :\n« ' + j.texte + ' »\nReprenez-en ce qu’il faut dans votre texte, puis cliquez de nouveau sur « Enregistrer ».');
            return;
          }
          enregistre = j.texte;
          if (zone.value === envoye) { zone.value = j.texte; }
          ok.disabled = !modifie();
          dire(modifie() ? '' : 'ok', modifie() ? 'Non enregistré.' : 'Enregistré.');
        })
        .catch(function (err) { ok.disabled = false; dire('ko', err.message); });
    });
  })();

  /* CE DOCUMENT VAUT AUSSI POUR UN AUTRE LOT : une confirmation qui nomme le document et le lot, puis la page se recharge. */
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('.dp-vaut') : null;
    if (!b) { return; }
    var f = fenetre('Ce document vaut aussi pour un autre lot', '<p>« ' + echapper(b.getAttribute('data-nom')) + ' » couvre-t-il aussi <strong>' + echapper(b.getAttribute('data-lot')) + '</strong> ?</p>'
      + '<p class="pg-note">Ouvrez le document pour le vérifier. Le fichier n’est pas copié : il sera visible sur les deux lots. Cette page ne permet pas de retirer ce choix ; en cas d’erreur, utilisez « Signaler une erreur ».</p>'
      + '<p><button type="button" class="dp-ok">Oui, il couvre aussi ce lot</button></p><div class="pg-res" role="status" aria-live="polite"></div>');
    var go = f.querySelector('.dp-ok'), res = f.querySelector('.pg-res');
    go.addEventListener('click', function (e) {
      e.stopPropagation();
      go.disabled = true;
      res.className = 'pg-res'; res.textContent = 'Enregistrement…';
      envoyer('/depot/aussi', { compte: corps.getAttribute('data-compte'), id: b.getAttribute('data-doc'), occupation: b.getAttribute('data-occupation') })
        .then(function () { window.location.reload(); })
        .catch(function (err) { go.disabled = false; res.className = 'pg-res ko'; res.textContent = err.message; });
    });
  });

  /* LES PROPOSITIONS DE L'ANALYSE : une ligne, une décision. Après un classement la page se recharge pour montrer la pièce en place. */
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('.dp-valider, .dp-ecarter') : null;
    if (!b) { return; }
    var ligne = b.closest('.dp-pl'), etat = ligne.querySelector('.dp-pe'), valider = b.classList.contains('dp-valider');
    var boutons = ligne.querySelectorAll('button');
    var bloquer = function (v) { [].forEach.call(boutons, function (x) { x.disabled = v; }); };
    bloquer(true);
    etat.textContent = valider ? 'Classement en cours…' : '';
    envoyer('/depot/proposition', { compte: corps.getAttribute('data-compte'), item: ligne.getAttribute('data-item'), action: valider ? 'valider' : 'ecarter', date_doc: ligne.querySelector('.dp-date').value })
      .then(function () {
        if (valider) { window.location.reload(); return; }
        ligne.parentNode.removeChild(ligne);
      })
      .catch(function (err) { bloquer(false); etat.textContent = err.message; });
  });

  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') { return; }
    [].forEach.call(document.querySelectorAll('.pgv-fond'), function (f) { f.hidden = true; });
  });

  document.addEventListener('click', function (e) {
    var t = e.target.closest ? e.target : null;
    if (!t) { return; }
    var ouvre = t.closest('[data-ouvre]');
    if (ouvre) { document.getElementById(ouvre.getAttribute('data-ouvre')).hidden = false; return; }
    if (t.closest('[data-ferme]')) { t.closest('.pgv-fond').hidden = true; return; }
    if (t.closest('[data-jeter]')) { var j = t.closest('.pgv-fond'); j.parentNode.removeChild(j); return; }

    var d = t.closest('.dp-deplacer');
    if (d) {
      var ligne = d.closest('.pg-doc'), compte = corps.getAttribute('data-compte'), idDoc = d.getAttribute('data-doc');
      var fm = fenetre('Mal classé : déplacer', '<p class="pg-note">' + echapper(ligne.querySelector('.pg-doc-nom').textContent) + '</p><div class="dp-dep-corps"><p class="pg-note">Chargement…</p></div><div class="pg-res" role="status" aria-live="polite"></div>');
      var zoneD = fm.querySelector('.dp-dep-corps'), dit = fm.querySelector('.pg-res');
      fetch('/depot/deplacer?compte=' + encodeURIComponent(compte) + '&id=' + encodeURIComponent(idDoc), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j.erreur) { throw new Error(j.erreur); }
          if (!j.cibles.length) { zoneD.innerHTML = '<p class="pg-note">Aucun autre élément de ce propriétaire n’attend ce type de document. Utilisez « Signaler une erreur ».</p>'; return; }
          zoneD.innerHTML = '<p>Aujourd’hui chez : <b>' + echapper(j.chez) + '</b></p><label>Le déplacer vers<select class="dp-dep-vers"><option value="">Choisissez…</option>'
            + j.cibles.map(function (c) { return '<option value="' + echapper(c.v) + '">' + echapper(c.libelle) + '</option>'; }).join('') + '</select></label><p><button type="button" class="dp-ok" disabled>Déplacer</button></p>';
          var vers = zoneD.querySelector('select'), ok = zoneD.querySelector('.dp-ok');
          vers.addEventListener('change', function () { ok.disabled = !vers.value; });
          ok.addEventListener('click', function (ev) {
            ev.stopPropagation();
            if (!vers.value) { return; }
            ok.disabled = true; dit.className = 'pg-res'; dit.textContent = 'Déplacement…';
            envoyer('/depot/deplacer', { compte: compte, id: idDoc, vers: vers.value })
              .then(function (r) { dit.className = 'pg-res ok'; dit.textContent = r.message; window.setTimeout(function () { window.location.reload(); }, 1200); })
              .catch(function (err) { ok.disabled = false; dit.className = 'pg-res ko'; dit.textContent = err.message; });
          });
        })
        .catch(function (err) { zoneD.innerHTML = ''; dit.className = 'pg-res ko'; dit.textContent = err.message; });
      return;
    }

    var da = t.closest('.dp-dater');
    if (da) {
      var maintenant = new Date(), jourMax = maintenant.getFullYear() + '-' + ('0' + (maintenant.getMonth() + 1)).slice(-2) + '-' + ('0' + maintenant.getDate()).slice(-2);
      var fd0 = fenetre('Date du document', '<p class="pg-note">' + echapper(da.closest('.pg-doc').querySelector('.pg-doc-nom').textContent) + '</p><label>La date écrite sur le document<input type="date" class="dp-date-doc" max="' + jourMax + '" value="' + echapper(da.getAttribute('data-date')) + '"></label>'
        + '<p><button type="button" class="dp-ok">Enregistrer la date</button></p><div class="pg-res" role="status" aria-live="polite"></div>');
      var champ = fd0.querySelector('.dp-date-doc'), bon = fd0.querySelector('.dp-ok'), retour = fd0.querySelector('.pg-res');
      champ.focus();
      bon.addEventListener('click', function (ev) {
        ev.stopPropagation();
        if (!champ.value) { retour.className = 'pg-res ko'; retour.textContent = 'Indiquez la date écrite sur le document.'; return; }
        bon.disabled = true; retour.className = 'pg-res'; retour.textContent = 'Enregistrement…';
        envoyer('/depot/dater', { compte: corps.getAttribute('data-compte'), id: da.getAttribute('data-doc'), date: champ.value })
          .then(function (r) { retour.className = 'pg-res ok'; retour.textContent = r.message; window.setTimeout(function () { window.location.reload(); }, 900); })
          .catch(function (err) { bon.disabled = false; retour.className = 'pg-res ko'; retour.textContent = err.message; });
      });
      return;
    }

    var s = t.closest('.dp-signaler');
    if (s) {
      var nom = s.closest('.pg-doc').querySelector('.pg-doc-nom').textContent;
      var f = fenetre('Signaler une erreur', '<p class="pg-note">' + echapper(nom) + '</p><label>Qu’est-ce qui ne va pas ?<textarea class="dp-zone" maxlength="500"></textarea></label>'
        + '<p><button type="button" class="dp-ok">Envoyer le signalement</button></p><div class="pg-res" role="status" aria-live="polite"></div>');
      var go = f.querySelector('.dp-ok'), res = f.querySelector('.pg-res'), zone = f.querySelector('textarea');
      zone.focus();
      go.addEventListener('click', function (ev) {
        ev.stopPropagation();
        if (!zone.value.trim()) { res.className = 'pg-res ko'; res.textContent = 'Dites en une ligne ce qui ne va pas.'; return; }
        go.disabled = true;
        envoyer('/depot/signaler', { compte: corps.getAttribute('data-compte'), id: s.getAttribute('data-doc'), message: zone.value.trim() })
          .then(function (r) {
            res.className = 'pg-res ok'; res.textContent = r.message;
            var m = document.createElement('span'); m.className = 'dp-signale'; m.textContent = 'Signalé'; s.parentNode.replaceChild(m, s);
          })
          .catch(function (err) { go.disabled = false; res.className = 'pg-res ko'; res.textContent = err.message; });
      });
      return;
    }

    var traiter = t.closest('.dp-traiter');
    if (traiter) {
      traiter.disabled = true;
      envoyer('/depot/signalement/traiter', { signalement: traiter.getAttribute('data-id') })
        .then(function () { window.location.reload(); })
        .catch(function (err) { traiter.disabled = false; traiter.textContent = err.message; });
      return;
    }

    var choisir = t.closest('.dp-choisir');
    if (choisir) {
      var z = document.querySelector('.dp-choix');
      var liste = document.getElementById('pgd');
      var ouvrir = z.hidden;
      z.hidden = !ouvrir;
      if (liste) { liste.hidden = ouvrir; }
      choisir.textContent = ouvrir ? 'Annuler' : 'Changer de dossier';
      if (ouvrir) { choixDansLePanneau(z); }
      return;
    }
  });
})();

/* LOT VACANT, PRÉAVIS : la question « vacant ? » se confirme à l'écran, la copie du préavis se charge à côté de la case, la liste se filtre. */
(function () {
  'use strict';
  var corps = document.querySelector('main.dp-corps');
  if (!corps) { return; }
  var jeton = corps.getAttribute('data-jeton');
  function poster(url, champs) {
    var fd = new FormData();
    fd.append('csrf', jeton);
    Object.keys(champs).forEach(function (k) { fd.append(k, champs[k]); });
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.json().catch(function () { throw new Error('Le serveur a refusé la demande (HTTP ' + r.status + ').'); }); })
      .then(function (j) { if (j.erreur) { throw new Error(j.erreur); } return j; });
  }
  /* Un geste sur une zone : ses commandes se bloquent, un échec les rend et dit pourquoi. */
  function noter(url, champs, zone, reussi, rate) {
    var dit = zone.querySelector('.dp-pe');
    var bloquer = function (oui) { [].forEach.call(zone.querySelectorAll('input,button'), function (e) { e.disabled = oui; }); };
    dit.textContent = 'Enregistrement…';
    bloquer(true);
    poster(url, champs).then(reussi || function () { window.location.reload(); })
      .catch(function (err) { bloquer(false); if (rate) { rate(); } dit.textContent = err.message; });
  }
  function charger(zone, fichiers) {
    if (!fichiers || !fichiers.length) { return; }
    if (fichiers.length > 1) { zone.querySelector('.dp-pe').textContent = 'Un seul fichier à la fois ici. Rien n’a été chargé.'; return; }
    noter('/depot/deposer', { compte: corps.getAttribute('data-compte'), famille: 'locataire', cle: 'preavis', id: zone.getAttribute('data-occupation'), type_code: 'conge', fichier: fichiers[0] }, zone);
  }

  document.addEventListener('change', function (ev) {
    var c = ev.target;
    if (!c.classList) { return; }
    if (c.classList.contains('dp-vacant')) {
      var z = c.closest('.dp-etat-lot'), q = z.querySelector('.dp-confirme');
      if (c.checked) { q.hidden = false; return; }          /* cocher OUVRE la confirmation ; rien ne s'enregistre encore */
      if (q) { q.hidden = true; }
      if (z.getAttribute('data-vacant') === '1') {
        noter('/depot/lot-vacant', { compte: corps.getAttribute('data-compte'), bien: c.getAttribute('data-bien'), vacant: '0' }, z, null, function () { c.checked = true; });
      }
    } else if (c.classList.contains('dp-preavis')) {
      var l = c.closest('.dp-etat-lot');
      noter('/depot/preavis', { compte: corps.getAttribute('data-compte'), occupation: l.getAttribute('data-occupation'), actif: c.checked ? '1' : '0', fin: '' }, l, null,
        function () { c.checked = !c.checked; });
    } else if (c.classList.contains('dp-preavis-fic')) {
      charger(c.closest('.dp-etat-lot'), c.files);
    }
  });

  ['dragover', 'drop'].forEach(function (type) {
    document.addEventListener(type, function (ev) {
      var j = ev.target.closest ? ev.target.closest('.dp-joindre') : null;
      if (!j || !ev.dataTransfer || [].indexOf.call(ev.dataTransfer.types, 'Files') < 0) { return; }
      ev.preventDefault();
      ev.stopPropagation();
      if (type === 'drop') { charger(j.closest('.dp-etat-lot'), ev.dataTransfer.files); }
    }, true);
  });

  document.addEventListener('click', function (ev) {
    if (!ev.target.closest) { return; }
    var date = ev.target.closest('.dp-preavis-date');
    if (date) {
      var l = date.closest('.dp-etat-lot');
      noter('/depot/preavis', { compte: corps.getAttribute('data-compte'), occupation: l.getAttribute('data-occupation'), actif: '1', fin: l.querySelector('.dp-preavis-fin').value }, l);
      return;
    }
    var annuler = ev.target.closest('.dp-annuler');
    if (annuler) {
      var z = annuler.closest('.dp-etat-lot');
      z.querySelector('.dp-confirme').hidden = true;
      z.querySelector('.dp-vacant').checked = false;
      return;
    }
    /* FIN DE GESTION : la fenêtre s'ouvre et se ferme comme les autres ; seul « Confirmer » enregistre */
    var finir = ev.target.closest('.dp-fin-ok');
    if (finir) {
      var f = finir.closest('.dp-fin-form'), dit = f.querySelector('.dp-pe');
      var cause = f.querySelector('.dp-fin-cause').value, precision = f.querySelector('.dp-fin-precision').value.trim();
      var fic = f.querySelector('.dp-fin-fic'), sans = f.querySelector('.dp-fin-sans-courrier');
      var choisi = f.courrierDepose || (fic.files && fic.files[0]) || null;
      if (!cause) { dit.textContent = 'Choisissez la cause.'; return; }
      if (cause === 'autre' && !precision) { dit.textContent = 'Expliquez la cause.'; return; }
      if (!choisi && f.getAttribute('data-courrier') !== '1' && !(sans && sans.checked)) {
        dit.textContent = 'Chargez le courrier de résiliation, ou cochez « Je n’ai pas encore le courrier ».';
        return;
      }
      var dateFin = f.querySelector('.dp-fin-date').value, trimestre = f.querySelector('.dp-fin-trimestre').value;
      if (!dateFin && !trimestre) { dit.textContent = 'Indiquez la date de fin de gestion, ou à défaut son trimestre.'; return; }
      var champs = { compte: f.getAttribute('data-compte'), actif: '1', cause: cause, precision: precision, date_fin: dateFin, trimestre: trimestre, sans_courrier: sans && sans.checked ? '1' : '0' };
      if (choisi) { champs.fichier = choisi; }
      noter('/depot/fin-gestion', champs, f);
      return;
    }
    var rouvrir = ev.target.closest('.dp-fin-rouvrir');
    if (rouvrir) {
      noter('/depot/fin-gestion', { compte: rouvrir.getAttribute('data-compte'), actif: '0' }, rouvrir.closest('[data-zone]'));
      return;
    }
    var rep = ev.target.closest('[data-reponse]');
    if (rep) {
      /* « Bien vendu » et « Perte de gestion » sortent le lot : un premier clic arme le bouton, en évidence ; le second enregistre */
      if (rep.classList.contains('dp-sortir') && !rep.classList.contains('arme')) {
        [].forEach.call(document.querySelectorAll('.dp-sortir.arme'), desarmer);
        rep.setAttribute('data-texte', rep.textContent);
        rep.textContent = 'Confirmer : ' + rep.textContent.toLowerCase() + ' ?';
        rep.classList.add('arme');
        window.setTimeout(function () { desarmer(rep); }, 6000);
        return;
      }
      var zone = rep.closest('[data-zone]');
      var ligne = rep.closest('.dp-vl');
      noter('/depot/lot-vacant', { compte: rep.getAttribute('data-compte'), bien: rep.getAttribute('data-bien'), vacant: rep.getAttribute('data-reponse') }, zone,
        ligne ? function () {
          /* sur la liste : la ligne se marque, les compteurs suivent, la page ne se recharge pas */
          var mot = { '1': 'Vacant confirmé', 'occupe': 'Noté occupé', 'vendu': 'Bien vendu', 'perte': 'Perte de gestion', '0': 'Annulé' }[rep.getAttribute('data-reponse')];
          var vue = ligne.closest('.dp-vue');
          [].forEach.call(ligne.querySelectorAll('button'), function (b) { b.remove(); });
          ligne.querySelector('.dp-pe').textContent = '✓ ' + mot;
          ligne.classList.add('fait');
          var n = document.querySelector('.dp-filtres [data-vue="' + vue.getAttribute('data-nom') + '"] b');
          if (n) { n.textContent = Math.max(0, parseInt(n.textContent, 10) - 1); }
          var vers = { '1': 'vacant', 'occupe': 'occupe', 'vendu': 'vendu', 'perte': 'perte' }[rep.getAttribute('data-reponse')];
          var m = vers && document.querySelector('.dp-filtres [data-vue="' + vers + '"] b');
          if (m) { m.textContent = parseInt(m.textContent, 10) + 1; }
          perime = true;   /* les autres vues se rechargent au prochain changement de filtre */
        } : null);
      return;
    }
    var filtre = ev.target.closest('.dp-filtres [data-vue]');
    if (filtre) {
      montrer(filtre.getAttribute('data-vue'));
      if (perime) { window.location.reload(); }
    }
  });

  function desarmer(b) {
    if (b.classList.contains('arme')) { b.classList.remove('arme'); b.textContent = b.getAttribute('data-texte'); }
  }
  /* LE COURRIER DE RÉSILIATION : choisi ou glissé. Dans la fenêtre il attend « Confirmer » ; sur le bandeau (courrier manquant) il se classe tout de suite */
  function retenirCourrier(zone, fichiers) {
    if (!fichiers || !fichiers.length) { return; }
    var apres = zone.querySelector('.dp-fin-courrier-fic');
    var cadre = zone.closest('[data-zone]');
    if (fichiers.length > 1) { cadre.querySelector('.dp-pe').textContent = 'Un seul fichier à la fois ici. Rien n’a été chargé.'; return; }
    if (apres) { noter('/depot/fin-gestion', { compte: apres.getAttribute('data-compte'), actif: 'courrier', fichier: fichiers[0] }, cadre); return; }
    cadre.courrierDepose = fichiers[0];
    zone.querySelector('.dp-fin-nom').textContent = '✓ ' + fichiers[0].name;
    zone.classList.add('choisi');
    var sans = cadre.querySelector('.dp-fin-sans-courrier');
    if (sans) { sans.checked = false; }
    cadre.querySelector('.dp-pe').textContent = '';
  }
  document.addEventListener('change', function (ev) {
    var c = ev.target;
    if (c.classList && (c.classList.contains('dp-fin-fic') || c.classList.contains('dp-fin-courrier-fic'))) { retenirCourrier(c.closest('.dp-fin-zone'), c.files); }
  });
  ['dragover', 'drop'].forEach(function (type) {
    document.addEventListener(type, function (ev) {
      var fen = ev.target.closest ? ev.target.closest('#dp-fin-fenetre,.dp-fin-zone') : null;
      if (!fen || !ev.dataTransfer || [].indexOf.call(ev.dataTransfer.types, 'Files') < 0) { return; }
      ev.preventDefault();                                   /* un fichier lâché à côté ne s'ouvre pas à la place de la page */
      ev.stopPropagation();
      var zone = ev.target.closest('.dp-fin-zone');
      if (type === 'drop' && zone) { retenirCourrier(zone, ev.dataTransfer.files); }
    }, true);
  });

  /* UN CLIC SUR UNE PIÈCE QUI A UN DOCUMENT LE MONTRE tout de suite (le plus récent) ; le panneau reste dessous pour les autres et pour déposer */
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('button[data-pg]') : null;
    if (!b || b.getAttribute('aria-expanded') !== 'true') { return; }   /* `pieces_gestion.js` a déjà ouvert (ou refermé) le panneau */
    var pan = document.getElementById(b.getAttribute('data-pg'));
    var voir = pan ? pan.querySelector('.pg-doc a[data-doc-id]') : null;
    if (voir) { voir.click(); }
  });

  /* « PAS DANS LE ONEDRIVE » : la pièce reste manquante, l'analyse ne la cherche plus ; « Annuler » le retire. */
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('.dp-abs-go, .dp-abs-non') : null;
    if (!b) { return; }
    var zone = b.closest('.dp-abs'), e = zone.querySelector('.dp-abs-e');
    b.disabled = true;
    e.className = 'dp-abs-e'; e.textContent = 'Enregistrement…';
    envoyer('/depot/absent', { compte: corps.getAttribute('data-compte'), famille: zone.getAttribute('data-famille'), cle: zone.getAttribute('data-cle'), id: zone.getAttribute('data-id'),
      action: b.classList.contains('dp-abs-go') ? 'marquer' : 'annuler' })
      .then(function () { window.location.reload(); })
      .catch(function (err) { b.disabled = false; e.className = 'dp-abs-e ko'; e.textContent = err.message; });
  });

  /* « LANCER L'ANALYSE DU DOSSIER » : la tâche tourne sur le serveur (Claude) ; la page lit son avancement, puis se recharge pour montrer les propositions. */
  (function () {
    var bloc = document.querySelector('.dp-an');
    if (!bloc) { return; }
    var go = bloc.querySelector('.dp-an-go'), etat = bloc.querySelector('.dp-an-etat'), compte = bloc.getAttribute('data-compte'), minuteur = null, vu = false;
    var chrono = bloc.querySelector('.dp-an-chrono'), base = 0, depart = 0, tic = null;
    function formater(s) { return s < 60 ? s + ' s' : Math.floor(s / 60) + ' min ' + ('0' + (s % 60)).slice(-2) + ' s'; }
    function afficher() { chrono.textContent = '⏱ ' + formater(base + Math.floor((Date.now() - depart) / 1000)); }
    function chronometrer(ecoule) {   /* à titre indicatif : le temps écoulé vient du serveur, la seconde est comptée ici */
      if (ecoule < 0) { if (tic) { clearInterval(tic); tic = null; } chrono.textContent = ''; return; }
      base = ecoule; depart = Date.now(); afficher();
      if (!tic) { tic = setInterval(afficher, 1000); }
    }
    function dire(j) { etat.textContent = j.texte || ''; etat.classList.remove('ko'); chronometrer(typeof j.ecoule === 'number' ? j.ecoule : -1); }
    function suivre() {
      fetch('/depot/analyse?compte=' + encodeURIComponent(compte), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j.erreur) { throw new Error(j.erreur); }
          dire(j);
          if (j.etat === 'en_cours') { vu = true; minuteur = setTimeout(suivre, 4000); return; }
          go.disabled = false;
          if (vu && j.etat === 'fini') { window.location.reload(); }
        })
        .catch(function (err) { go.disabled = false; etat.textContent = err.message; etat.classList.add('ko'); });
    }
    go.addEventListener('click', function () {
      go.disabled = true;
      etat.textContent = 'Lancement…'; etat.classList.remove('ko');
      envoyer('/depot/analyse', { compte: compte })
        .then(function (j) { dire(j); vu = true; minuteur = setTimeout(suivre, 3000); })
        .catch(function (err) { go.disabled = false; etat.textContent = err.message; etat.classList.add('ko'); });
    });
    if (bloc.getAttribute('data-etat') === 'en_cours') { go.disabled = true; vu = true; chronometrer(parseInt(chrono.getAttribute('data-ecoule'), 10)); minuteur = setTimeout(suivre, 2000); }
  })();

  /* STATUT D'UNE PIÈCE : pas en notre possession · pas à jour · pas nécessaire ; « Annuler » le retire. */
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('.dp-st-go, .dp-st-non') : null;
    if (!b) { return; }
    var zone = b.closest('.dp-st'), e = zone.querySelector('.dp-st-e');
    var poser = b.classList.contains('dp-st-go');
    [].forEach.call(zone.querySelectorAll('button'), function (x) { x.disabled = true; });
    e.className = 'dp-st-e'; e.textContent = 'Enregistrement…';
    envoyer('/depot/statut', { compte: corps.getAttribute('data-compte'), famille: zone.getAttribute('data-famille'), cle: zone.getAttribute('data-cle'), id: zone.getAttribute('data-id'),
      action: poser ? 'poser' : 'annuler', statut: poser ? b.getAttribute('data-statut') : '' })
      .then(function () { window.location.reload(); })
      .catch(function (err) { [].forEach.call(zone.querySelectorAll('button'), function (x) { x.disabled = false; }); e.className = 'dp-st-e ko'; e.textContent = err.message; });
  });

  /* LOCATAIRES : supprimer (deux clics), ajouter un locataire ou un colocataire (nom puis « Ajouter »), annuler un retrait. */
  document.addEventListener('click', function (ev) {
    var t = ev.target.closest ? ev.target.closest('.dp-loc-retirer, .dp-loc-ajout, .dp-loc-x, .dp-loc-ok, .dp-loc-annuler') : null;
    if (!t) { return; }
    var zone = t.closest('.dp-loc, .dp-retire'), dit = zone.querySelector('.dp-pe');
    var envoi = function (champs) {
      [].forEach.call(zone.querySelectorAll('button,input'), function (x) { x.disabled = true; });
      dit.textContent = 'Enregistrement…';
      envoyer('/depot/locataire', Object.assign({ compte: corps.getAttribute('data-compte') }, champs))
        .then(function () { window.location.reload(); })
        .catch(function (err) { [].forEach.call(zone.querySelectorAll('button,input'), function (x) { x.disabled = false; }); dit.textContent = err.message; });
    };
    if (t.classList.contains('dp-loc-annuler')) { envoi({ action: 'annuler_retrait', cle: zone.getAttribute('data-cle') }); return; }
    if (t.classList.contains('dp-loc-retirer')) {
      if (!t.classList.contains('confirme')) {
        t.classList.add('confirme'); t.textContent = 'Confirmer : n’est plus locataire';
        dit.textContent = 'Un second clic confirme. Aucun bail n’est clos dans MBI.';
        return;
      }
      if (zone.getAttribute('data-ajout')) { envoi({ action: 'retirer_ajout', ajout: zone.getAttribute('data-ajout') }); return; }
      envoi({ action: 'retirer', occupation: zone.getAttribute('data-occupation'), tiers: zone.getAttribute('data-tiers') });
      return;
    }
    var form = zone.querySelector('.dp-loc-form');
    if (t.classList.contains('dp-loc-ajout')) {
      form.hidden = false; form.setAttribute('data-type', t.getAttribute('data-type'));
      form.querySelector('.dp-loc-nom').placeholder = t.getAttribute('data-type') === 'colocataire' ? 'Nom du colocataire' : 'Nom et prénom du locataire';
      form.querySelector('.dp-loc-nom').focus();
      return;
    }
    if (t.classList.contains('dp-loc-x')) { form.hidden = true; dit.textContent = ''; return; }
    var nom = form.querySelector('.dp-loc-nom').value.trim();
    if (nom.length < 2) { dit.textContent = 'Écrivez le nom du locataire.'; return; }
    envoi({ action: 'ajouter', bien: zone.getAttribute('data-bien'), occupation: form.getAttribute('data-type') === 'colocataire' ? (zone.getAttribute('data-occupation') || '0') : '0', nom: nom, type: form.getAttribute('data-type') || 'nouveau' });
  });

  var perime = false;
  function montrer(nom) {
    var vues = document.querySelectorAll('.dp-vue');
    if (!vues.length) { return; }
    if (!document.querySelector('.dp-vue[data-nom="' + nom + '"]')) { nom = 'tous'; }
    [].forEach.call(vues, function (v) { v.hidden = v.getAttribute('data-nom') !== nom; });
    [].forEach.call(document.querySelectorAll('.dp-filtres [data-vue]'), function (b) { b.classList.toggle('on', b.getAttribute('data-vue') === nom); b.setAttribute('aria-pressed', b.classList.contains('on')); });
    history.replaceState(null, '', nom === 'tous' ? window.location.pathname + window.location.search : '#' + nom);
  }
  if (window.location.hash) { montrer(window.location.hash.slice(1)); }
})();
