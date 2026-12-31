/* SILTRAG2027 — dessin du badge (format A6, 300 ppp) à partir de l'inscription enregistrée */
(function () {
  "use strict";
  var DATES = "21 – 24 avril 2027 · Conakry";
  var COULEURS = {
    "Visiteur": "#1560c0", "Professionnel": "#323b6f", "Entreprise": "#0f7c8a", "Institution": "#8a1f2d",
    "Exposant": "#0a7a42", "Partenaire": "#8a6a1f", "Média": "#6b2fa0"
  };
  var W = 1240, H = 1748;

  function el(id) { return document.getElementById(id); }
  var params = new URLSearchParams(location.search);
  var token = params.get("t") || "";
  var sent = params.get("envoi");

  function loadImage(src) {
    return new Promise(function (ok, ko) {
      var i = new Image();
      i.onload = function () { ok(i); };
      i.onerror = ko;
      i.src = src;
    });
  }
  /* Sans accès à Google Fonts, le badge est dessiné avec une police du système. */
  function loadFonts() {
    var wait = new Promise(function (ok) { setTimeout(ok, 4000); });
    var fonts = ["800 80px Montserrat", "700 40px Montserrat", "600 40px Montserrat"].map(function (f) {
      return document.fonts.load(f, "Éé");
    });
    return Promise.race([Promise.all(fonts).catch(function () {}), wait]);
  }

  /* Écrit un texte centré sur maxLines lignes au plus, en réduisant la taille si nécessaire. */
  function fitText(g, text, o) {
    var size = o.size, lines;
    for (;; size -= 2) {
      g.font = o.weight + " " + size + "px Montserrat, Arial, sans-serif";
      lines = wrap(g, text, o.width);
      var fits = lines.length <= o.maxLines && lines.every(function (l) { return g.measureText(l).width <= o.width; });
      if (fits || size <= o.min) break;
    }
    lines = lines.slice(0, o.maxLines);
    g.fillStyle = o.color;
    g.textAlign = o.align || "center";
    lines.forEach(function (l, i) { g.fillText(l, o.x, o.y + i * size * 1.18, o.width); });
    return o.y + (lines.length - 1) * size * 1.18;
  }
  function wrap(g, text, width) {
    var lines = [], line = "";
    text.split(" ").forEach(function (word) {
      var next = line ? line + " " + word : word;
      if (line && g.measureText(next).width > width) { lines.push(line); line = word; } else line = next;
    });
    lines.push(line);
    return lines;
  }
  function roundRect(g, x, y, w, h, r) {
    g.beginPath();
    g.moveTo(x + r, y);
    g.arcTo(x + w, y, x + w, y + h, r);
    g.arcTo(x + w, y + h, x, y + h, r);
    g.arcTo(x, y + h, x, y, r);
    g.arcTo(x, y, x + w, y, r);
    g.closePath();
  }

  function draw(d, photo, logo) {
    var g = el("badge").getContext("2d");
    g.fillStyle = "#fff";
    g.fillRect(0, 0, W, H);

    var grad = g.createLinearGradient(0, 0, W, 380);
    grad.addColorStop(0, "#0f2a73");
    grad.addColorStop(0.55, "#1560c0");
    grad.addColorStop(1, "#20a4e6");
    g.fillStyle = grad;
    g.fillRect(0, 0, W, 380);
    var lw = 640, lh = lw * logo.naturalHeight / logo.naturalWidth;
    g.drawImage(logo, (W - lw) / 2, 50, lw, lh);
    fitText(g, DATES, { x: W / 2, y: 335, width: 1100, size: 42, min: 30, weight: 700, color: "#fff", maxLines: 1 });
    ["#ce1126", "#fcd116", "#009460"].forEach(function (c, i) {
      g.fillStyle = c;
      g.fillRect(i * W / 3, 380, W / 3 + 1, 14);
    });

    var pw = 432, ph = 540, px = (W - pw) / 2, py = 434;
    g.save();
    roundRect(g, px, py, pw, ph, 28);
    g.clip();
    g.drawImage(photo, px, py, pw, ph);
    g.restore();
    roundRect(g, px, py, pw, ph, 28);
    g.lineWidth = 6;
    g.strokeStyle = "#e3e7f0";
    g.stroke();

    var y = fitText(g, d.nom, { x: W / 2, y: 1062, width: 1100, size: 76, min: 38, weight: 800, color: "#121a33", maxLines: 2 });
    y = fitText(g, d.fonction, { x: W / 2, y: y + 62, width: 1100, size: 40, min: 26, weight: 600, color: "#46506b", maxLines: 1 });
    fitText(g, d.organisation, { x: W / 2, y: y + 54, width: 1100, size: 40, min: 26, weight: 700, color: "#1560c0", maxLines: 1 });

    g.fillStyle = COULEURS[d.type] || "#323b6f";
    g.fillRect(0, 1296, W, 104);
    fitText(g, d.type.toUpperCase(), { x: W / 2, y: 1370, width: 1100, size: 60, min: 40, weight: 800, color: "#fff", maxLines: 1 });

    var qr = qrcode(0, "M");
    qr.addData(d.verification);
    qr.make();
    var n = qr.getModuleCount(), cell = Math.floor(284 / n), qx = 110, qy = 1400 + Math.round((348 - n * cell) / 2);
    g.fillStyle = "#000";
    for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) {
      if (qr.isDark(r, c)) g.fillRect(qx + c * cell, qy + r * cell, cell, cell);
    }

    var tx = 470;
    fitText(g, "N° " + d.numero, { x: tx, y: 1535, width: 700, size: 54, min: 36, weight: 800, color: "#121a33", maxLines: 1, align: "left" });
    fitText(g, "Scannez le code pour vérifier l’authenticité de ce badge.", { x: tx, y: 1600, width: 700, size: 34, min: 26, weight: 600, color: "#46506b", maxLines: 2, align: "left" });
  }

  function fail(title, text) {
    el("titre").textContent = title;
    el("texte").textContent = text;
  }

  fetch("api/badge.php?t=" + encodeURIComponent(token), { cache: "no-store" })
    .then(function (r) {
      if (r.status === 404) { fail("Badge introuvable", "Ce lien ne correspond à aucune inscription. Utilisez le lien reçu par e-mail."); return null; }
      if (r.status === 410) { fail("Badge annulé", "Ce badge n’est plus valable. Pour toute question, écrivez à contact@siltrag.com."); return null; }
      if (!r.ok) throw new Error("statut " + r.status);
      return r.json();
    })
    .then(function (d) {
      if (!d) return;
      return Promise.all([loadImage(d.photo), loadImage("assets/img/logo-siltrag-blanc.png"), loadFonts()]).then(function (res) {
        draw(d, res[0], res[1]);
        var canvas = el("badge");
        canvas.setAttribute("aria-label", "Badge " + d.type + " de " + d.nom + ", numéro " + d.numero);
        canvas.hidden = false;
        el("titre").textContent = sent ? "Merci pour votre inscription !" : "Votre badge SILTRAG 2027";
        el("texte").textContent = sent === "ok"
          ? "Votre demande a bien été envoyée. Un e-mail de confirmation vous a été adressé avec le lien de votre badge : pensez à vérifier vos courriers indésirables."
          : sent === "sans-mail"
            ? "Votre demande a bien été enregistrée, mais l’e-mail de confirmation n’a pas pu partir. Téléchargez votre badge maintenant et gardez l’adresse de cette page."
            : "Présentez ce badge, imprimé ou sur votre téléphone, à l’entrée du salon.";
        el("signature").hidden = !sent;
        canvas.toBlob(function (b) {
          var a = el("telecharger");
          a.href = URL.createObjectURL(b);
          a.download = "badge-" + d.numero + ".png";
          el("actions").hidden = false;
        }, "image/png");
      });
    })
    .catch(function () {
      fail("Badge indisponible pour le moment", "Vérifiez votre connexion internet, puis rechargez cette page.");
    });

  el("imprimer").addEventListener("click", function () { window.print(); });
})();
