// badge.js — Badge de certification embarquable PeerdBy, a coller sur la page d'un editeur.
//
// Script CLASSIQUE (pas un module ES, contrairement a certify-sdk.js) : il est charge par
// `<script src="…/trust/badge.js" data-cert="CERT-…" data-variant="simple|compact|card">`
// sans `type="module"`, donc il s'execute immediatement et lit sa propre balise via
// `document.currentScript`. Il scanne aussi les ancrages `[data-peerdby-badge][data-cert]`
// (compat integration historique + multi-badge sur une meme page).
//
// Rendu FIDELE a la maquette V8 validee (docs/mockups-badge/badge-final.html) :
//   - 3 variantes : "simple" (pilule lien -> page de verif, fleche diagonale),
//     "compact" (pilule bouton qui DEPLIE la fiche expert, fleche verticale),
//     "card" (fiche expert complete toujours affichee). Defaut : "card".
//   - Symbole de confiance = BOUCLIER vert plein + check blanc (jamais une pastille ronde).
//   - Logo PeerdBy = cercles entrelaces teal + wordmark serif "Peerd"(ink)+"by"(teal).
//   - Phrase : "Contenu certifie et relu par <b>Nom</b>, <titre teal>" — "Contenu" PAS en gras.
//
// Contraintes (spec `certification-badge-card`, volet security S3) :
//   - ZERO dependance, pas d'`eval` ni de `Function()` (compatible CSP stricte), pas de
//     `innerHTML` / `insertAdjacentHTML` / `document.write` — toute donnee reseau passe par
//     `textContent` ou des attributs poses programmatiquement (anti-XSS absolu).
//   - Rendu dans un Shadow DOM `open` (isolation CSS bidirectionnelle vs le CSS du CMS hote).
//     La <style> du shadow est un LITTERAL constant, jamais interpole avec des donnees reseau.
//   - Responsive par CONTAINER QUERY (pas media query) : le badge s'adapte a la largeur de
//     SON conteneur (colonne d'article etroite), pas a celle de la fenetre.
//   - URL (`verify_url`, `avatar_url`) : validees `https:` avant tout usage en href/src.
//   - fetch `credentials:"omit"` + `referrerPolicy:"no-referrer"`, non bloquant, timeout ~4 s.
//     Jamais de carte vide ni d'exception : sur erreur, fallback minimal vers /verify.
//
// Le badge reflete le statut LIVE du certificat (il fetch a chaque chargement de page). Une
// revocation se materialise donc en <= max-age du JSON (5 min).

(function () {
  "use strict";

  var CERT_RE = /^CERT-\d{4}-[a-z0-9]{12}$/;
  var FETCH_TIMEOUT_MS = 4000;

  var SVG_NS = "http://www.w3.org/2000/svg";

  // ---- SVG statiques, codes en dur (jamais depuis le reseau — spec S3) -------------------
  // Construits element par element via createElementNS/setAttribute (pas d'innerHTML), a
  // partir de constantes locales uniquement : aucune donnee reseau ne touche ce markup.

  function svg(viewBox) {
    var e = document.createElementNS(SVG_NS, "svg");
    e.setAttribute("viewBox", viewBox);
    e.setAttribute("aria-hidden", "true");
    return e;
  }

  function svgChild(tag, attrs) {
    var e = document.createElementNS(SVG_NS, tag);
    for (var k in attrs) {
      if (Object.prototype.hasOwnProperty.call(attrs, k)) {
        e.setAttribute(k, attrs[k]);
      }
    }
    return e;
  }

  /** Bouclier vert plein + check blanc — symbole de confiance unique (maquette #shield). */
  function shieldSvg() {
    var s = svg("0 0 24 24");
    s.setAttribute("class", "sh");
    s.appendChild(
      svgChild("path", {
        d: "M12 2.2l7 2.6v5.4c0 4.6-3 8.8-7 10.1-4-1.3-7-5.5-7-10.1V4.8l7-2.6z",
        fill: "#0e7c5e",
      }),
    );
    s.appendChild(
      svgChild("path", {
        d: "M8.6 12.2l2.3 2.3 4.5-4.7",
        fill: "none",
        stroke: "#fff",
        "stroke-width": "2.1",
        "stroke-linecap": "round",
        "stroke-linejoin": "round",
      }),
    );
    return s;
  }

  /** Bouclier barre (etat degrade : suspendu / revoque). Herite de stroke via currentColor. */
  function shieldOffSvg() {
    var s = svg("0 0 24 24");
    s.setAttribute("fill", "none");
    s.appendChild(
      svgChild("path", {
        d: "M12 2.2l7 2.6v5.4c0 4.6-3 8.8-7 10.1-4-1.3-7-5.5-7-10.1V4.8l7-2.6z",
        "stroke-width": "2",
        "stroke-linejoin": "round",
      }),
    );
    s.appendChild(
      svgChild("path", {
        d: "M8.5 15.5l7-7",
        "stroke-width": "2",
        "stroke-linecap": "round",
      }),
    );
    return s;
  }

  /** Check seul (mention "Expert verifie"). */
  function checkSvg() {
    var s = svg("0 0 24 24");
    s.setAttribute("fill", "none");
    s.appendChild(
      svgChild("path", {
        d: "M5 13l4 4L19 7",
        "stroke-width": "3",
        "stroke-linecap": "round",
        "stroke-linejoin": "round",
      }),
    );
    return s;
  }

  /** Logo PeerdBy : cercles entrelaces teal (le wordmark texte est pose a cote en DOM). */
  function peerdbyMarkSvg() {
    var s = svg("0 0 52 40");
    s.appendChild(
      svgChild("circle", {
        cx: "18", cy: "20", r: "14", fill: "none", stroke: "#0e7c5e", "stroke-width": "2.4",
      }),
    );
    s.appendChild(
      svgChild("circle", {
        cx: "34", cy: "20", r: "14", fill: "none", stroke: "#0e7c5e", "stroke-width": "2.4",
        "stroke-dasharray": "5 3.5", "stroke-dashoffset": "2",
      }),
    );
    s.appendChild(
      svgChild("line", {
        x1: "22", y1: "20", x2: "30", y2: "20", stroke: "#0e7c5e", "stroke-width": "2.4",
        "stroke-linecap": "round",
      }),
    );
    return s;
  }

  /** Silhouette avatar grise (fallback quand pas de photo). */
  function avatarSilhouetteSvg() {
    var s = svg("0 0 24 24");
    s.appendChild(
      svgChild("path", {
        d: "M12 12a4.2 4.2 0 100-8.4 4.2 4.2 0 000 8.4zm0 2.2c-4.3 0-7.6 2.2-7.6 5.2V21h15.2v-1.4c0-3-3.3-5.2-7.6-5.2z",
      }),
    );
    return s;
  }

  // ---- Feuille de style du shadow (LITTERAL constant — jamais de donnee reseau) ----------
  // Tokens charte repris de la maquette V8 (hex exacts).
  var STYLE = [
    ":host{all:initial;display:block;container-type:inline-size}",
    "*{box-sizing:border-box}",
    ".root{",
    "font-family:'DM Sans',system-ui,-apple-system,'Segoe UI',Roboto,sans-serif;",
    "color:#0d0d0b;line-height:1.5;-webkit-font-smoothing:antialiased}",
    "svg{display:block}",

    /* ---- bouclier : la forme teal est dans le SVG, pas de pastille autour ---- */
    ".shield{display:inline-flex;align-items:center;justify-content:center;flex:none}",
    ".shield svg{width:22px;height:22px;display:block}",

    /* ---- logo PeerdBy ---- */
    ".pb-logo{display:inline-flex;align-items:center;gap:5px;flex:none}",
    ".pb-logo svg{width:26px;height:20px;flex:none}",
    ".pb-logo .wm{font-family:'DM Serif Display',Georgia,'Times New Roman',serif;",
    "font-size:16px;line-height:1;letter-spacing:-.3px;white-space:nowrap}",
    ".pb-logo .wm .a{color:#0d0d0b}.pb-logo .wm .b{color:#0e7c5e}",

    /* ============ PILL (simple + compact, etat ferme = en-tete ouvert) ============
       Le wrapper .cx ne porte NI radius NI ombre en l'etat ferme : la pilule
       (.cx-head, 999px) porte sa propre ombre. OUVERT (compact) : le wrapper garde
       la LARGEUR DU CONTENU (verrouillee en JS) et porte radius + ombre. */
    /* FERME : block pleine largeur (le pill dedans fait sa largeur-contenu via
       width:fit-content ; sans border/ombre sur .cx, le wrapper est invisible et
       seul le pill se voit). OUVERT : la largeur est VERROUILLEE en JS sur celle du
       pill ferme (pas de saut), et .cx porte radius + ombre de la carte entiere. */
    ".cx{display:block;width:100%;max-width:100%}",
    ".cx.open{display:inline-block;width:auto;max-width:720px;",
    "box-shadow:0 1px 3px rgba(0,0,0,.06),0 4px 16px rgba(0,0,0,.04);border-radius:16px}",

    /* EN-TETE = le pill. Ferme = pilule. Ouvert = bandeau haut. padding IDENTIQUE
       ferme/ouvert (pas de saut). Le radius change INSTANTANEMENT (non anime). */
    ".cx-head{box-sizing:border-box;display:flex;width:fit-content;max-width:100%;",
    "align-items:center;gap:10px;min-height:44px;margin:0;padding:8px 20px;",
    "background:#fff;border:1px solid rgba(13,13,11,.1);border-radius:999px;cursor:pointer;",
    "font-family:inherit;font-size:14px;text-align:left;color:#0d0d0b;overflow:hidden;",
    "appearance:none;-webkit-appearance:none;text-decoration:none;",
    "transition:box-shadow .15s ease,border-color .15s ease;",
    "box-shadow:0 1px 3px rgba(0,0,0,.06),0 4px 16px rgba(0,0,0,.04)}",
    ".cx-head:hover{border-color:#0e7c5e;",
    "box-shadow:0 0 0 1px rgba(14,124,94,.15),0 4px 24px rgba(14,124,94,.12)}",
    ".cx-head:focus-visible{outline:2px solid #0e7c5e;outline-offset:2px}",
    ".cx-head:active{transform:translateY(1px)}",
    /* ouvert : MEME padding, MEME layout — radius (instantane) + bordure basse changent */
    ".cx.open .cx-head{width:100%;border-radius:16px 16px 0 0;",
    "border-bottom:1px solid rgba(13,13,11,.08);box-shadow:none;overflow:visible}",

    ".cx-head .sep{width:1px;height:18px;background:rgba(13,13,11,.1);flex:none}",
    /* le TEXTE est le seul element qui cede : il se tronque (…) quand la place
       manque. Bouclier (gauche) + logo+chevron (droite) sont flex:none = FIXES. */
    ".cx-head .phrase{font-size:14px;color:rgba(13,13,11,.7);flex:0 1 auto;min-width:0;",
    "line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}",
    ".cx-head .phrase b{color:#0d0d0b;font-weight:600}",
    ".cx-head .phrase .exp{color:#0a6a50;font-weight:600}",
    ".cx-head .chev{font-size:11px;color:rgba(13,13,11,.7);flex:none;transition:transform .2s;margin-left:2px}",
    /* compact DEPLIANT : la fleche ↓ pivote en ↑ a l'ouverture */
    ".cx.open .cx-head .chev{transform:rotate(180deg)}",
    /* desktop : p-full visible, p-short masque. Declare AVANT la container query
       (meme specificite) pour que le @container puisse inverser par ordre source. */
    ".cx-head .phrase .p-short{display:none}",

    /* CORPS deplie (grid-rows + opacity) — SEUL element anime au dépliage */
    ".cx-body{display:grid;grid-template-rows:0fr;opacity:0;",
    "transition:grid-template-rows .28s ease,opacity .2s ease}",
    ".cx.open .cx-body{grid-template-rows:1fr;opacity:1}",
    ".cx-body>.inner{overflow:hidden}",
    ".cx-card{border:1px solid rgba(13,13,11,.1);border-top:none;border-radius:0 0 16px 16px;",
    "background:#fff;padding:20px 24px 24px}",

    /* ============ CARTE (variante card + corps deplie du compact) ============ */
    ".hd{display:flex;gap:16px;align-items:center}",
    ".ava{width:56px;height:56px;border-radius:999px;flex:none;background:rgba(13,13,11,.08);",
    "display:flex;align-items:flex-end;justify-content:center;overflow:hidden}",
    ".ava svg{width:42px;height:42px;fill:rgba(13,13,11,.4)}",
    ".ava img{width:100%;height:100%;object-fit:cover}",
    ".id{min-width:0}",
    ".name{font-family:'DM Serif Display',Georgia,'Times New Roman',serif;font-size:20px;line-height:1.1}",
    ".role{font-size:14px;color:rgba(13,13,11,.7);margin-top:4px}",
    ".verified{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;",
    "color:#0a6a50;margin-top:8px}",
    ".verified svg{width:14px;height:14px;stroke:#0a6a50}",
    ".bio{font-size:14px;color:rgba(13,13,11,.7);line-height:1.55;margin:16px 0 0}",
    ".foot{display:flex;align-items:center;justify-content:space-between;margin-top:16px;",
    "padding-top:16px;border-top:1px solid rgba(13,13,11,.1);flex-wrap:wrap;gap:8px}",
    ".foot .date{font-size:13px;color:rgba(13,13,11,.7)}.foot .date b{color:#0d0d0b;font-weight:600}",
    ".foot a{font-size:13px;font-weight:600;color:#0a6a50;text-decoration:none;min-height:24px;",
    "display:inline-flex;align-items:center}",
    ".foot a:hover{color:#0e7c5e;text-decoration:underline}",
    ".foot a:focus-visible{outline:2px solid #0e7c5e;outline-offset:2px;border-radius:4px}",

    /* carte autonome (variante card) */
    ".B{width:100%;max-width:560px;border:1px solid rgba(13,13,11,.1);border-radius:16px;",
    "background:#fff;box-shadow:0 1px 3px rgba(0,0,0,.06),0 4px 16px rgba(0,0,0,.04)}",
    ".B-top{display:flex;align-items:center;justify-content:space-between;gap:12px;",
    "padding:16px 20px;border-bottom:1px solid rgba(13,13,11,.08)}",
    ".B-top .l{display:flex;align-items:center;gap:10px;font-size:14px;font-weight:600;color:#0d0d0b}",
    ".B-in{padding:20px}",

    /* ---- etats degrades (suspended / revoked / erreur) ---- */
    ".B-banner{display:flex;align-items:flex-start;gap:12px;padding:16px 20px}",
    ".B-banner .ico{flex:none;margin-top:1px}",
    ".B-banner .ico svg{width:20px;height:20px;display:block}",
    ".B-banner b{font-size:14px;display:block}",
    ".B-banner .sub{font-size:13px;color:rgba(13,13,11,.7);margin-top:2px;display:block}",
    ".B-banner.warn{background:#fdf0e3}.B-banner.warn b{color:#c8620a}.B-banner.warn .ico svg{stroke:#c8620a}",
    ".B-banner.bad{background:#fdeaea}.B-banner.bad b{color:#b83232}.B-banner.bad .ico svg{stroke:#b83232}",
    ".B-banner.neutral{background:#f7f5f0}.B-banner.neutral b{color:#0d0d0b}",
    ".B-degraded .foot{border-top:none;margin-top:0;padding-top:0}",

    /* ============ RESPONSIVE PAR CONTAINER QUERY (pas media query) ============
       Le badge mesure la largeur de SON conteneur (colonne d'article), pas la fenetre.
       < 600px : pill full-width rectangle, texte court, logo = symbole seul. */
    "@container (max-width:600px){",
    ".cx{display:block;width:100%}",
    ".cx-head{width:100%;padding:10px 14px;gap:10px;border-radius:14px;align-items:center}",
    ".cx.open .cx-head{padding:12px 16px;border-radius:14px 14px 0 0}",
    ".cx-head .shield svg{width:20px;height:20px}",
    ".cx-head .sep{display:none}",
    ".cx-head .phrase{white-space:normal;flex:0 1 auto;min-width:0;line-height:1.3}",
    ".cx-head .phrase .p-full{display:none}",
    ".cx-head .phrase .p-short{display:inline}",
    ".cx-head .pb-logo{margin-left:auto}",
    ".cx-head .pb-logo svg{width:22px;height:17px}",
    ".cx-head .pb-logo .wm{display:none}",
    ".cx-card{padding:16px}",
    ".foot{flex-direction:column;align-items:flex-start;gap:10px}",
    ".B-top{flex-wrap:wrap;row-gap:8px}",
    ".B-top .pb-logo svg{width:22px;height:17px}",
    ".B-top .pb-logo .wm{display:none}",
    ".B-in{padding:16px}",
    ".name{font-size:18px}",
    "}",
  ].join("");

  // ---- Helpers DOM surs -----------------------------------------------------------------
  function el(tag, cls) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    return e;
  }

  function textSpan(cls, value) {
    var e = el("span", cls);
    e.textContent = value;
    return e;
  }

  function isHttps(url) {
    try {
      return new URL(url).protocol === "https:";
    } catch (e) {
      return false;
    }
  }

  /** Date ISO -> "21 sept. 2026" (ou null si non parsable). */
  function formatDateFr(iso) {
    if (!iso) return null;
    var d = new Date(iso);
    if (isNaN(d.getTime())) return null;
    try {
      return new Intl.DateTimeFormat("fr-FR", {
        day: "numeric",
        month: "short",
        year: "numeric",
      }).format(d);
    } catch (e) {
      return null;
    }
  }

  // ---- Fabriques de fragments partages --------------------------------------------------

  /** Bouclier dans son conteneur .shield. */
  function shield() {
    var s = el("span", "shield");
    s.setAttribute("aria-hidden", "true");
    s.appendChild(shieldSvg());
    return s;
  }

  /** Logo PeerdBy complet (symbole + wordmark). */
  function peerdbyLogo() {
    var logo = el("span", "pb-logo");
    logo.setAttribute("aria-hidden", "true");
    logo.appendChild(peerdbyMarkSvg());
    var wm = el("span", "wm");
    wm.appendChild(textSpan("a", "Peerd"));
    wm.appendChild(textSpan("b", "by"));
    logo.appendChild(wm);
    return logo;
  }

  /**
   * Phrase du pill : "Contenu certifie et relu par <b>Nom</b>, <exp>titre</exp>".
   * Deux variantes DOM (p-full + p-short), le CSS bascule par container query.
   * "Contenu" JAMAIS en gras ; le nom en gras ; le titre en teal.
   */
  function pillPhrase(displayName, title) {
    var phrase = el("span", "phrase");
    phrase.setAttribute("aria-hidden", "true");

    var full = el("span", "p-full");
    if (displayName) {
      full.appendChild(document.createTextNode("Contenu certifié et relu par "));
      var b = el("b");
      b.textContent = displayName; // reseau -> textContent
      full.appendChild(b);
      if (title) {
        full.appendChild(document.createTextNode(", "));
        full.appendChild(textSpan("exp", title)); // reseau -> textContent
      }
    } else {
      full.appendChild(textSpan("b", "Contenu certifié et relu"));
    }
    phrase.appendChild(full);

    var short = el("span", "p-short");
    short.appendChild(textSpan("b", "Contenu certifié et relu"));
    phrase.appendChild(short);

    return phrase;
  }

  /** Libelle accessible du pill (pour aria-label du bouton/lien). */
  function pillAriaLabel(displayName, title, action) {
    var who = displayName
      ? "par " + displayName + (title ? ", " + title : "")
      : "par un expert";
    return "Contenu certifié et relu " + who + " — certifié par PeerdBy. " + action;
  }

  /** Lien "Verifier ce certificat ↗" (toujours valide https). */
  function verifyLink(verifyUrl) {
    var a = el("a");
    a.href = verifyUrl;
    a.target = "_blank";
    a.rel = "noopener noreferrer";
    a.textContent = "Vérifier ce certificat ↗";
    return a;
  }

  /** Pied de carte : date + lien verif. */
  function cardFooter(dateFr, verifyUrl) {
    var foot = el("div", "foot");
    var date = el("span", "date");
    if (dateFr) {
      date.appendChild(document.createTextNode("Relu et certifié le "));
      var b = el("b");
      b.textContent = dateFr; // reseau -> textContent
      date.appendChild(b);
    } else {
      date.textContent = "Contenu certifié";
    }
    foot.appendChild(date);
    foot.appendChild(verifyLink(verifyUrl));
    return foot;
  }

  /** En-tete d'identite (avatar + nom serif + titre + "Expert verifie · domaines"). */
  function identityHeader(expert, domain) {
    var hd = el("div", "hd");

    var ava = el("div", "ava");
    var avatarUrl = expert.avatar_url;
    if (typeof avatarUrl === "string" && isHttps(avatarUrl)) {
      var img = el("img");
      img.src = avatarUrl;
      img.alt = "";
      img.loading = "lazy";
      img.referrerPolicy = "no-referrer";
      ava.appendChild(img);
    } else {
      ava.appendChild(avatarSilhouetteSvg());
    }
    hd.appendChild(ava);

    var id = el("div", "id");
    if (expert.display_name) {
      id.appendChild(textSpan("name", expert.display_name));
    }
    var title = expertTitle(expert);
    if (title) {
      var role = el("div", "role");
      role.textContent = title;
      id.appendChild(role);
    }
    if (expert.verified !== false) {
      var verified = el("span", "verified");
      verified.appendChild(checkSvg());
      var label = domain ? "Expert vérifié · " + domain : "Expert vérifié";
      verified.appendChild(document.createTextNode(" "));
      verified.appendChild(textSpan(null, label));
      id.appendChild(verified);
    }
    hd.appendChild(id);
    return hd;
  }

  /**
   * Domaines affiches : les noms figes a la signature (`expert.domains`, le principal d'abord) ;
   * a defaut, l'identifiant d'avant (`domain`).
   */
  function domainLabel(expert, payload) {
    var names = [];
    if (Array.isArray(expert.domains)) {
      expert.domains.forEach(function (d) {
        if (d && typeof d.name === "string" && d.name.trim()) names.push(d.name.trim());
      });
    }
    if (names.length) return names.join(", ");
    return expert.domain || payload.domain || null;
  }

  /** Titre affiche : `title` seul (le nom est dans display_name). Fallback job_title/institution. */
  function expertTitle(expert) {
    var t = expert.title;
    if (typeof t === "string" && t.trim()) return t.trim();
    var parts = [];
    ["job_title", "institution"].forEach(function (k) {
      var v = expert[k];
      if (typeof v === "string" && v.trim()) parts.push(v.trim());
    });
    return parts.length ? parts.join(" · ") : null;
  }

  // ---- Corps de carte (partage compact deplie + variante card) --------------------------
  /** Contenu interieur d'une fiche expert nominale (hd + bio + foot), status active. */
  function expertFicheInner(payload, verifyUrl) {
    var frag = document.createDocumentFragment();
    var expert = payload.expert || {};
    frag.appendChild(identityHeader(expert, domainLabel(expert, payload)));
    if (expert.bio) {
      var bio = el("p", "bio");
      bio.textContent = expert.bio; // reseau -> textContent
      frag.appendChild(bio);
    }
    frag.appendChild(cardFooter(formatDateFr(payload.certified_at), verifyUrl));
    return frag;
  }

  // ---- Variante CARD : carte autonome (bandeau + fiche OU bandeau degrade) ---------------
  function buildCard(payload, verifyUrl) {
    var card = el("div", "B");

    var status = payload && payload.status;
    if (status === "suspended" || status === "revoked") {
      card.className = "B B-degraded";
      card.appendChild(degradedBanner(status));
      var inBad = el("div", "B-in");
      var footBad = el("div", "foot");
      footBad.appendChild(peerdbyLogo());
      footBad.appendChild(verifyLink(verifyUrl));
      inBad.appendChild(footBad);
      card.appendChild(inBad);
      return card;
    }

    if (status === "active" && payload.expert) {
      var top = el("div", "B-top");
      var l = el("div", "l");
      l.appendChild(shield());
      l.appendChild(textSpan(null, "Contenu certifié et relu"));
      top.appendChild(l);
      top.appendChild(peerdbyLogo());
      card.appendChild(top);

      var inOk = el("div", "B-in");
      inOk.appendChild(expertFicheInner(payload, verifyUrl));
      card.appendChild(inOk);
      return card;
    }

    // Erreur reseau / statut inattendu : fallback minimal (bandeau neutre).
    card.className = "B B-degraded";
    card.appendChild(degradedBanner("error"));
    var inErr = el("div", "B-in");
    var footErr = el("div", "foot");
    footErr.appendChild(peerdbyLogo());
    footErr.appendChild(verifyLink(verifyUrl));
    inErr.appendChild(footErr);
    card.appendChild(inErr);
    return card;
  }

  /** Bandeau degrade (suspended / revoked / error). */
  function degradedBanner(kind) {
    if (kind === "error") {
      var neutral = el("div", "B-banner neutral");
      var icoN = el("span", "shield");
      icoN.appendChild(shieldSvg());
      neutral.appendChild(icoN);
      var dN = el("div");
      var bN = el("b");
      bN.textContent = "Contenu certifié et relu";
      dN.appendChild(bN);
      neutral.appendChild(dN);
      return neutral;
    }
    var warn = kind === "suspended";
    var banner = el("div", "B-banner " + (warn ? "warn" : "bad"));
    var ico = el("span", "ico");
    ico.appendChild(shieldOffSvg());
    banner.appendChild(ico);
    var d = el("div");
    var b = el("b");
    b.textContent = warn ? "Certification suspendue" : "Certification révoquée";
    d.appendChild(b);
    var sub = el("span", "sub");
    sub.textContent = warn
      ? "Cette certification est suspendue — ce contenu n'est plus garanti pour l'instant."
      : "Cette certification a été retirée — ce contenu n'est plus garanti.";
    d.appendChild(sub);
    banner.appendChild(d);
    return banner;
  }

  // ---- Variante SIMPLE : pilule lien -> page de verif (fleche diagonale) -----------------
  function buildSimple(payload, verifyUrl) {
    var expert = (payload && payload.status === "active" && payload.expert) || {};
    var a = el("a", "cx-head");
    a.href = verifyUrl;
    a.target = "_blank";
    a.rel = "noopener noreferrer";
    a.setAttribute(
      "aria-label",
      pillAriaLabel(expert.display_name, expertTitle(expert), "Vérifier sur PeerdBy."),
    );
    a.appendChild(shield());
    a.appendChild(pillPhrase(expert.display_name, null)); // variante simple : nom seul, sans expertise
    a.appendChild(sep());
    a.appendChild(peerdbyLogo());
    var chev = el("span", "chev");
    chev.setAttribute("aria-hidden", "true");
    chev.textContent = "↗";
    a.appendChild(chev);

    var wrap = el("div", "cx");
    wrap.appendChild(a);
    return wrap;
  }

  function sep() {
    var s = el("span", "sep");
    s.setAttribute("aria-hidden", "true");
    return s;
  }

  // ---- Variante COMPACT : pilule bouton qui DEPLIE la fiche (fleche verticale) -----------
  function buildCompact(payload, verifyUrl, bodyId) {
    var expert = (payload && payload.status === "active" && payload.expert) || {};
    var status = payload && payload.status;

    var wrap = el("div", "cx");

    var head = el("button", "cx-head");
    head.type = "button";
    head.setAttribute("aria-expanded", "false");
    head.setAttribute("aria-controls", bodyId);
    head.setAttribute(
      "aria-label",
      pillAriaLabel(
        expert.display_name,
        expertTitle(expert),
        "Afficher la fiche de l'expert.",
      ),
    );
    head.appendChild(shield());
    head.appendChild(pillPhrase(expert.display_name, expertTitle(expert)));
    head.appendChild(sep());
    head.appendChild(peerdbyLogo());
    var chev = el("span", "chev");
    chev.setAttribute("aria-hidden", "true");
    chev.textContent = "↓";
    head.appendChild(chev);
    wrap.appendChild(head);

    var body = el("div", "cx-body");
    body.id = bodyId;
    var inner = el("div", "inner");
    var ccard = el("div", "cx-card");

    if (status === "suspended" || status === "revoked") {
      ccard.appendChild(degradedBanner(status));
      var dfoot = el("div", "foot");
      dfoot.style.borderTop = "none";
      dfoot.style.marginTop = "12px";
      dfoot.appendChild(verifyLink(verifyUrl));
      ccard.appendChild(dfoot);
    } else if (status === "active" && payload.expert) {
      ccard.appendChild(expertFicheInner(payload, verifyUrl));
    } else {
      ccard.appendChild(degradedBanner("error"));
      var efoot = el("div", "foot");
      efoot.style.borderTop = "none";
      efoot.style.marginTop = "12px";
      efoot.appendChild(verifyLink(verifyUrl));
      ccard.appendChild(efoot);
    }

    inner.appendChild(ccard);
    body.appendChild(inner);
    wrap.appendChild(body);

    // Depliage SANS saut de largeur : on verrouille la largeur du wrapper sur celle
    // du pill ferme avant d'ouvrir (exigence : largeur constante ferme <-> ouvert).
    head.addEventListener("click", function () {
      var open = wrap.classList.contains("open");
      if (!open) {
        wrap.style.width = Math.ceil(head.getBoundingClientRect().width) + "px";
        wrap.classList.add("open");
        head.setAttribute("aria-expanded", "true");
      } else {
        wrap.classList.remove("open");
        wrap.style.width = "";
        head.setAttribute("aria-expanded", "false");
      }
    });

    return wrap;
  }

  // ---- Montage d'un badge sur un ancrage -------------------------------------------------
  function mount(anchor, certId, variant, registryOrigin) {
    // verify_url derive LOCALEMENT de cert_id : independant du fetch, toujours dispo.
    var localVerify = registryOrigin + "/app/verify/" + certId;

    var host = document.createElement("div");
    host.setAttribute("data-peerdby-badge-host", "");
    var shadow = host.attachShadow({ mode: "open" });

    var style = document.createElement("style");
    style.textContent = STYLE; // LITTERAL constant
    shadow.appendChild(style);

    var root = el("div", "root");
    shadow.appendChild(root);

    var bodyId = "pb-body-" + certId;

    function render(payload) {
      var verify =
        payload && isHttps(payload.verify_url) ? payload.verify_url : localVerify;

      root.textContent = "";
      var node;
      if (variant === "simple") {
        node = buildSimple(payload, verify);
      } else if (variant === "compact") {
        node = buildCompact(payload, verify, bodyId);
      } else {
        node = buildCard(payload, verify);
      }
      root.appendChild(node);
    }

    // Etat initial : rend immediatement le squelette de la variante (pill / carte degradee)
    // avec le verify_url local. Le fetch le rejoue avec les vraies donnees.
    render(null);

    anchor.parentNode.insertBefore(host, anchor);

    if (typeof fetch !== "function") return;

    var controller =
      typeof AbortController !== "undefined" ? new AbortController() : null;
    var timer = controller
      ? setTimeout(function () {
          controller.abort();
        }, FETCH_TIMEOUT_MS)
      : null;

    var opts = {
      credentials: "omit",
      referrerPolicy: "no-referrer",
      cache: "default",
    };
    if (controller) opts.signal = controller.signal;

    fetch(registryOrigin + "/api/public/badge/" + certId, opts)
      .then(function (res) {
        if (timer) clearTimeout(timer);
        if (res.status === 404) return { __notfound: true };
        if (!res.ok) return null;
        return res.json().catch(function () {
          return null;
        });
      })
      .then(function (payload) {
        // 404 / pending_url -> ne RIEN afficher (retrait du host). Spec : badge invisible.
        if (payload && payload.__notfound) {
          if (host.parentNode) host.parentNode.removeChild(host);
          return;
        }
        if (payload && payload.status === "pending_url") {
          if (host.parentNode) host.parentNode.removeChild(host);
          return;
        }
        // avatar_url RELATIVE -> resolue en absolue depuis l'origine du Registry AVANT
        // le rendu (isHttps attend une URL absolue).
        if (
          payload &&
          payload.expert &&
          typeof payload.expert.avatar_url === "string" &&
          payload.expert.avatar_url.charAt(0) === "/"
        ) {
          payload.expert.avatar_url = registryOrigin + payload.expert.avatar_url;
        }
        render(payload);
      })
      .catch(function () {
        if (timer) clearTimeout(timer);
        render(null); // reseau / timeout -> fallback minimal, jamais d'exception visible
      });
  }

  // ---- Resolution des ancrages + origine -------------------------------------------------
  function resolveOrigin(script) {
    var dv = script && script.getAttribute("data-verify");
    if (dv) {
      try {
        return new URL(dv).origin;
      } catch (e) {
        /* on tente le src ensuite */
      }
    }
    if (script && script.src) {
      try {
        return new URL(script.src).origin;
      } catch (e) {
        /* abandon */
      }
    }
    return null;
  }

  function normalizeVariant(raw) {
    if (raw === "simple") return "simple";
    if (raw === "compact") return "compact";
    return "card"; // inconnu / absent -> card
  }

  var script = document.currentScript;
  var origin = resolveOrigin(script);
  if (!origin) return; // sans origine fiable, on ne peut ni fetch ni deriver /verify

  // Cas A : data-cert sur la balise <script> elle-meme (integration simple).
  if (script) {
    var scriptCert = script.getAttribute("data-cert");
    if (scriptCert && CERT_RE.test(scriptCert)) {
      mount(script, scriptCert, normalizeVariant(script.getAttribute("data-variant")), origin);
    }
  }

  // Cas B : ancrages explicites [data-peerdby-badge][data-cert] (multi-badge / compat).
  var anchors = document.querySelectorAll("[data-peerdby-badge][data-cert]");
  for (var i = 0; i < anchors.length; i++) {
    var anchor = anchors[i];
    if (anchor === script) continue;
    var cert = anchor.getAttribute("data-cert");
    if (!cert || !CERT_RE.test(cert)) continue;
    mount(anchor, cert, normalizeVariant(anchor.getAttribute("data-variant")), origin);
  }
})();
