/* SILTRAG2027 — page ouverte par le code QR du badge */
(function () {
  "use strict";
  function el(id) { return document.getElementById(id); }
  function result(cls, title, text) {
    el("verif").className = "verif " + cls;
    el("titre").textContent = title;
    el("texte").textContent = text;
  }
  function alreadyIn(date) {
    var time = new Date(date).toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit", timeZone: "UTC" }).replace(":", "h");
    result("verif--deja", "Déjà entré aujourd’hui à " + time, "Ce badge a déjà servi aujourd’hui. Vérifiez l’identité de la personne avant de la laisser passer.");
  }
  var token = new URLSearchParams(location.search).get("t") || "";

  fetch("api/badge.php?t=" + encodeURIComponent(token), { cache: "no-store" })
    .then(function (r) { return r.json().then(function (d) { return { status: r.status, d: d }; }); })
    .then(function (res) {
      if (res.status === 404) {
        result("verif--ko", "Badge non reconnu", "Ce code ne correspond à aucune inscription au SILTRAG 2027.");
        return;
      }
      if (res.status === 410 && res.d.numero) {
        result("verif--ko", "Badge annulé", "Le badge " + res.d.numero + " (" + res.d.nom + ") n’est plus valable. Orientez la personne vers l’accueil.");
        return;
      }
      if (res.status !== 200) throw new Error("statut " + res.status);
      var d = res.d;
      if (!d.controle) {
        result("verif--ok", "✓ Badge authentique", "Comparez la photo et le nom avec la personne et son badge.");
        el("connexion").firstChild.href = "admin.php?t=" + encodeURIComponent(token);
        el("connexion").hidden = false;
      } else if (d.controle.entree) {
        alreadyIn(d.controle.entree);
      } else {
        result("verif--ok", "Badge valide", "Comparez la photo avec la personne, puis validez l’entrée.");
        el("valider").hidden = false;
      }
      ["nom", "type", "fonction", "organisation", "pays", "numero"].forEach(function (k) { el(k).textContent = d[k]; });
      el("date").textContent = new Date(d.date).toLocaleDateString("fr-FR", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" });
      el("photo").src = d.photo;
      el("photo").alt = "Photo de " + d.nom;
      el("fiche").hidden = false;
    })
    .catch(function () {
      result("", "Vérification impossible", "Le service ne répond pas : ce badge n’est ni confirmé ni refusé. Vérifiez la connexion internet, puis rechargez la page.");
    });

  el("valider").addEventListener("click", function () {
    var button = el("valider");
    button.disabled = true;
    fetch("api/entree.php", { method: "POST", body: new URLSearchParams({ t: token }) })
      .then(function (r) { return r.json().then(function (d) { return { status: r.status, d: d }; }); })
      .then(function (res) {
        if (res.status === 201) result("verif--ok", "✓ Entrée validée", "La personne peut entrer.");
        else if (res.status === 409) alreadyIn(res.d.entree);
        else if (res.status === 410) result("verif--ko", "Badge annulé", "Ce badge n’est plus valable. Orientez la personne vers l’accueil.");
        else if (res.status === 403) { window.location.href = "admin.php?t=" + encodeURIComponent(token); return; }
        else throw new Error("statut " + res.status);
        button.hidden = true;
      })
      .catch(function () {
        button.disabled = false;
        result("", "Entrée non enregistrée", "Le service ne répond pas. Vérifiez la connexion internet, puis réessayez.");
      });
  });
})();
