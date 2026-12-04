/* SILTRAG2027 — interactions du site */
(function () {
  "use strict";

  var CONTACT_EMAIL = "contact@siltrag.gn";
  // Ouverture officielle : mercredi 24 mars 2027, 08h00 heure de Conakry (GMT+0)
  var OPENING = Date.UTC(2027, 2, 24, 8, 0, 0);

  var header = document.getElementById("header");
  var nav = document.getElementById("nav");
  var burger = document.getElementById("burger");

  /* ---------- En-tête au défilement ---------- */
  function onScroll() {
    header.classList.toggle("is-scrolled", window.scrollY > 40);
  }
  onScroll();
  window.addEventListener("scroll", onScroll, { passive: true });

  /* ---------- Menu mobile ---------- */
  function setMenu(open) {
    nav.classList.toggle("is-open", open);
    burger.setAttribute("aria-expanded", String(open));
    burger.setAttribute("aria-label", open ? "Fermer le menu" : "Ouvrir le menu");
    document.body.classList.toggle("menu-open", open);
    header.classList.toggle("menu-is-open", open);
  }
  burger.addEventListener("click", function () {
    setMenu(burger.getAttribute("aria-expanded") !== "true");
  });
  nav.addEventListener("click", function (e) {
    if (e.target.closest("a")) setMenu(false);
  });
  document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && nav.classList.contains("is-open")) { setMenu(false); burger.focus(); }
  });
  document.addEventListener("click", function (e) {
    if (nav.classList.contains("is-open") && !nav.contains(e.target) && !burger.contains(e.target)) setMenu(false);
  });

  /* ---------- Lien actif dans le menu ---------- */
  var navLinks = Array.prototype.slice.call(document.querySelectorAll(".nav__list a"));
  var sections = navLinks
    .map(function (a) { return document.querySelector(a.getAttribute("href")); })
    .filter(Boolean);
  if ("IntersectionObserver" in window) {
    var spy = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        navLinks.forEach(function (a) {
          a.classList.toggle("is-active", a.getAttribute("href") === "#" + entry.target.id);
        });
      });
    }, { rootMargin: "-45% 0px -50% 0px" });
    sections.forEach(function (s) { spy.observe(s); });
  }

  /* ---------- Compte à rebours ---------- */
  var cd = {
    days: document.querySelector('[data-cd="days"]'),
    hours: document.querySelector('[data-cd="hours"]'),
    minutes: document.querySelector('[data-cd="minutes"]'),
    seconds: document.querySelector('[data-cd="seconds"]')
  };
  function pad(n) { return n < 10 ? "0" + n : String(n); }
  function tick() {
    var diff = Math.max(0, OPENING - Date.now());
    var s = Math.floor(diff / 1000);
    cd.days.textContent = Math.floor(s / 86400);
    cd.hours.textContent = pad(Math.floor((s % 86400) / 3600));
    cd.minutes.textContent = pad(Math.floor((s % 3600) / 60));
    cd.seconds.textContent = pad(s % 60);
    if (diff === 0) {
      document.querySelector(".countdown__label").textContent = "Le salon est ouvert !";
      clearInterval(timer);
    }
  }
  var timer = setInterval(tick, 1000);
  tick();

  /* ---------- Onglets du programme (accessibles au clavier) ---------- */
  var tabs = Array.prototype.slice.call(document.querySelectorAll('[role="tab"]'));
  function selectTab(tab, focus) {
    tabs.forEach(function (t) {
      var on = t === tab;
      t.setAttribute("aria-selected", String(on));
      t.tabIndex = on ? 0 : -1;
      document.getElementById(t.getAttribute("aria-controls")).hidden = !on;
    });
    if (focus) tab.focus();
  }
  tabs.forEach(function (tab, i) {
    tab.addEventListener("click", function () { selectTab(tab); });
    tab.addEventListener("keydown", function (e) {
      var next = null;
      if (e.key === "ArrowRight") next = tabs[(i + 1) % tabs.length];
      if (e.key === "ArrowLeft") next = tabs[(i - 1 + tabs.length) % tabs.length];
      if (e.key === "Home") next = tabs[0];
      if (e.key === "End") next = tabs[tabs.length - 1];
      if (next) { e.preventDefault(); selectTab(next, true); }
    });
  });

  /* ---------- Apparition au défilement ---------- */
  var reveals = document.querySelectorAll(".reveal");
  if ("IntersectionObserver" in window && !window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) { entry.target.classList.add("is-visible"); io.unobserve(entry.target); }
      });
    }, { threshold: 0.12, rootMargin: "0px 0px -40px 0px" });
    reveals.forEach(function (el) { io.observe(el); });
  } else {
    reveals.forEach(function (el) { el.classList.add("is-visible"); });
  }

  /* ---------- Boutons qui pré-sélectionnent le profil du formulaire ---------- */
  var typeSelect = document.getElementById("f-type");
  document.querySelectorAll("a[data-type]").forEach(function (a) {
    a.addEventListener("click", function () {
      var v = a.getAttribute("data-type");
      for (var i = 0; i < typeSelect.options.length; i++) {
        if (typeSelect.options[i].text === v) { typeSelect.selectedIndex = i; break; }
      }
    });
  });

  /* ---------- Formulaire : validation + envoi par messagerie ---------- */
  var form = document.getElementById("contact-form");
  var errorBox = document.getElementById("form-error");
  form.addEventListener("submit", function (e) {
    e.preventDefault();
    var fields = form.querySelectorAll("[required]");
    var firstInvalid = null;
    fields.forEach(function (f) {
      var ok = f.value.trim() !== "" && (f.type !== "email" || /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(f.value.trim()));
      f.classList.toggle("is-invalid", !ok);
      f.setAttribute("aria-invalid", String(!ok));
      if (!ok && !firstInvalid) firstInvalid = f;
    });
    if (firstInvalid) {
      errorBox.textContent = "Merci de renseigner votre nom et une adresse e-mail valide.";
      errorBox.hidden = false;
      firstInvalid.focus();
      return;
    }
    errorBox.hidden = true;

    var d = new FormData(form);
    var subject = "SILTRAG2027 — " + d.get("type") + " — " + d.get("nom");
    var body =
      "Profil : " + d.get("type") + "\n" +
      "Nom : " + d.get("nom") + "\n" +
      "Organisation : " + (d.get("organisation") || "-") + "\n" +
      "E-mail : " + d.get("email") + "\n" +
      "Téléphone : " + (d.get("telephone") || "-") + "\n\n" +
      (d.get("message") || "");
    window.location.href = "mailto:" + CONTACT_EMAIL +
      "?subject=" + encodeURIComponent(subject) +
      "&body=" + encodeURIComponent(body);
  });

  /* ---------- Année du pied de page ---------- */
  document.getElementById("year").textContent = new Date().getFullYear();
})();
