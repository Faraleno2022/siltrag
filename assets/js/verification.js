/* SILTRAG2027 — page ouverte par le code QR du badge */
(function () {
  "use strict";
  function el(id) { return document.getElementById(id); }
  function result(cls, title, text) {
    if (cls) el("verif").classList.add(cls);
    el("titre").textContent = title;
    el("texte").textContent = text;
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
      result("verif--ok", "✓ Badge authentique", "Comparez la photo et le nom avec la personne et son badge.");
      ["nom", "type", "fonction", "organisation", "pays", "numero"].forEach(function (k) { el(k).textContent = d[k]; });
      el("date").textContent = new Date(d.date).toLocaleDateString("fr-FR", { day: "numeric", month: "long", year: "numeric", timeZone: "UTC" });
      el("photo").src = d.photo;
      el("photo").alt = "Photo de " + d.nom;
      el("fiche").hidden = false;
    })
    .catch(function () {
      result("", "Vérification impossible", "Le service ne répond pas : ce badge n’est ni confirmé ni refusé. Vérifiez la connexion internet, puis rechargez la page.");
    });
})();
