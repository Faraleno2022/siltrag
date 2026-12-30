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

  /* ---------- Boutons qui pré-remplissent le formulaire ---------- */
  var form = document.getElementById("contact-form");
  function checkRadio(name, value) {
    form.querySelectorAll('input[name="' + name + '"]').forEach(function (r) {
      if (r.value === value) { r.checked = true; clearInvalid(r); }
    });
  }
  document.querySelectorAll("a[data-type], a[data-b2b], a[data-note]").forEach(function (a) {
    a.addEventListener("click", function () {
      if (a.dataset.type) checkRadio("type", a.dataset.type);
      if (a.dataset.b2b) checkRadio("b2b", a.dataset.b2b);
      var message = document.getElementById("f-message");
      if (a.dataset.note && !message.value.trim()) message.value = a.dataset.note;
    });
  });

  /* ---------- Formulaire d'inscription : validation + envoi par messagerie ---------- */
  var errorBox = document.getElementById("form-error");
  var thanks = document.getElementById("form-thanks");

  function isValid(f) {
    if (f.type === "radio") return !!form.querySelector('input[name="' + f.name + '"]:checked');
    if (f.type === "checkbox") return f.checked;
    var v = f.value.trim();
    if (f.type === "email") return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
    if (f.type === "tel") return v.replace(/\D/g, "").length >= 8;
    return v !== "";
  }
  function setInvalid(f, invalid) {
    f.classList.toggle("is-invalid", invalid);
    f.setAttribute("aria-invalid", String(invalid));
  }
  function clearInvalid(f) {
    form.querySelectorAll('[name="' + f.name + '"]').forEach(function (el) { setInvalid(el, false); });
  }
  form.addEventListener("input", function (e) {
    if (e.target.classList.contains("is-invalid") && isValid(e.target)) clearInvalid(e.target);
  });

  form.addEventListener("submit", function (e) {
    e.preventDefault();
    thanks.hidden = true;
    var firstInvalid = null;
    form.querySelectorAll("[required]").forEach(function (f) {
      var ok = isValid(f);
      setInvalid(f, !ok);
      if (!ok && !firstInvalid) firstInvalid = f;
    });
    if (firstInvalid) {
      errorBox.textContent = "Merci de compléter ou de corriger les champs signalés en rouge.";
      errorBox.hidden = false;
      firstInvalid.focus();
      return;
    }
    errorBox.hidden = true;

    var d = new FormData(form);
    function val(name) { return (d.get(name) || "").trim() || "-"; }
    var subject = "Inscription SILTRAG 2027 — " + val("type") + " — " + val("nom");
    var body = [
      "SILTRAG 2027 — FORMULAIRE D’INSCRIPTION",
      "",
      "1. INFORMATIONS PERSONNELLES",
      "Nom et prénom(s) : " + val("nom"),
      "Téléphone / WhatsApp : " + val("telephone"),
      "Adresse e-mail : " + val("email"),
      "Pays : " + val("pays"),
      "Fonction : " + val("fonction"),
      "",
      "2. INFORMATIONS PROFESSIONNELLES",
      "Entreprise / Institution : " + val("organisation"),
      "Secteur d’activité : " + val("secteur"),
      "",
      "3. PARTICIPATION",
      "Type de participant : " + val("type"),
      "Rencontres B2B : " + val("b2b"),
      "Attentes ou observations : " + val("message"),
      "",
      "4. CONFIRMATION",
      "Je confirme l’exactitude des informations fournies et souhaite participer au SILTRAG 2027."
    ].join("\r\n");
    window.location.href = "mailto:" + CONTACT_EMAIL +
      "?subject=" + encodeURIComponent(subject) +
      "&body=" + encodeURIComponent(body);
    thanks.hidden = false;
    thanks.focus();
  });

  /* ---------- Année du pied de page ---------- */
  document.getElementById("year").textContent = new Date().getFullYear();
})();
