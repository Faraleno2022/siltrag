/* Parcours complet : inscription, e-mails, badge, contrôle des entrées.
   Lancer : node tests/parcours.mjs   (PHP=chemin/vers/php si php n'est pas dans le PATH) */
import assert from "node:assert/strict";
import { execFileSync, spawn } from "node:child_process";
import { mkdtempSync, rmSync } from "node:fs";
import net from "node:net";
import { tmpdir } from "node:os";
import { join } from "node:path";

const PHP = process.env.PHP || "php";
const EXT = process.platform === "win32"
  ? ["-d", "extension_dir=ext", "-d", "extension=pdo_sqlite", "-d", "extension=gd", "-d", "extension=curl"] : [];
if (EXT.length && process.env.PHP) EXT[1] = "extension_dir=" + join(PHP, "..", "ext");
const RACINE = join(import.meta.dirname, "..");
const donnees = mkdtempSync(join(tmpdir(), "siltrag-"));

/* Faux serveur SMTP : garde les messages reçus. */
const courriers = [];
let smtpEnPanne = false;
const smtp = net.createServer((s) => {
  let tampon = "", data = false, m = { a: [] };
  const dire = (t) => s.write(t + "\r\n");
  s.on("error", () => {});
  dire("220 test");
  s.on("data", (d) => {
    tampon += d;
    for (;;) {
      const fin = data ? tampon.indexOf("\r\n.\r\n") : tampon.indexOf("\r\n");
      if (fin < 0) return;
      const ligne = tampon.slice(0, fin);
      tampon = tampon.slice(fin + (data ? 5 : 2));
      if (data) { m.texte = ligne; courriers.push(m); m = { a: [] }; data = false; dire("250 ok"); }
      else if (/^EHLO/i.test(ligne)) dire("250-test\r\n250 AUTH PLAIN");
      else if (/^AUTH PLAIN$/i.test(ligne)) dire("334 ");
      else if (/^MAIL/i.test(ligne)) { m.de = ligne; dire(smtpEnPanne ? "550 refus" : "250 ok"); }
      else if (/^RCPT/i.test(ligne)) { m.a.push(ligne); dire("250 ok"); }
      else if (/^DATA/i.test(ligne)) { data = true; dire("354 ok"); }
      else if (/^QUIT/i.test(ligne)) { dire("221 bye"); s.end(); }
      else { if (/^[A-Za-z0-9+/=]+$/.test(ligne)) m.auth = Buffer.from(ligne, "base64").toString(); dire("235 ok"); }
    }
  });
});
await new Promise((ok) => smtp.listen(0, "127.0.0.1", ok));

const PORT = 8000 + Math.floor(Math.random() * 1000);
const URL_SITE = `http://127.0.0.1:${PORT}`;
const ADMIN = "motdepasse-admin-test", EQUIPE = "code-equipe-test";
const php = spawn(PHP, [...EXT, "-S", `127.0.0.1:${PORT}`, "-t", RACINE], {
  env: { ...process.env, SILTRAG_DONNEES: donnees, SITE_URL: URL_SITE, SMTP_URL: `smtp://127.0.0.1:${smtp.address().port}`,
    SMTP_MDP: "secret-smtp", SILTRAG_MDP_ADMIN: ADMIN, SILTRAG_CODE_EQUIPE: EQUIPE, RENDER: "true" },
});
let journal = "";
php.stderr.on("data", (d) => { journal += d; });

const photo = execFileSync(PHP, [...EXT, "-r", "$i=imagecreatetruecolor(640,800);imagejpeg($i);"]);
let nInscrit = 0;
function inscrire(ip = "41.0.0.1", type = "Visiteur") {
  const d = new FormData();
  Object.entries({ nom: "Aïssatou Élodie Barry", telephone: "+224 600 00 00 00", email: `test${nInscrit++}@example.test`,
    pays: "Guinée", fonction: "Directrice", organisation: "Transports & Fils", secteur: "Port", type, b2b: "Oui",
    message: "Ligne 1\n.\nLigne 3", confirmation: "1" }).forEach(([k, v]) => d.set(k, v));
  d.set("photo", new Blob([photo], { type: "image/jpeg" }), "photo.jpg");
  return fetch(`${URL_SITE}/api/inscription.php`, { method: "POST", body: d, headers: { "CF-Connecting-IP": ip } });
}
/* Navigateur minimal : garde le cookie de session. */
function navigateur(ip = "41.0.0.9") {
  let cookie = "";
  const aller = async (chemin, corps) => {
    const r = await fetch(`${URL_SITE}/${chemin}`, { method: corps ? "POST" : "GET", redirect: "manual",
      headers: { cookie, "CF-Connecting-IP": ip }, body: corps && new URLSearchParams(corps) });
    for (const c of r.headers.getSetCookie()) cookie = c.split(";")[0];
    return r;
  };
  const csrf = async (chemin = "admin.php") => (await (await aller(chemin)).text()).match(/name="csrf" value="(\w+)"/)[1];
  return { aller, csrf, connexion: async (mdp, t = "") =>
    aller("admin.php", { csrf: await csrf(), action: "connexion", mot_de_passe: mdp, t }) };
}
const badge = (nav, t) => nav.aller(`api/badge.php?t=${t}`).then(async (r) => ({ statut: r.status, ...(await r.json()) }));

try {
  for (let i = 0; ; i++) {
    try { await fetch(`${URL_SITE}/api/inscription.php`); break; } catch (e) { if (i > 50) throw e; await new Promise((ok) => setTimeout(ok, 100)); }
  }

  // Inscription et e-mails
  let r = await inscrire();
  const { jeton, numero, email_envoye } = await r.json();
  assert.equal(r.status, 201);
  assert.equal(email_envoye, true);
  assert.equal(courriers.length, 2);
  const [confirmation, avis] = courriers;
  const corps = (m) => Buffer.from(m.texte.split("\r\n\r\n")[1], "base64").toString();
  assert.match(confirmation.auth, /contact@siltrag\.com\0secret-smtp$/);
  assert.match(confirmation.de, /<contact@siltrag\.com>/);
  assert.match(confirmation.a[0], /<test0@example\.test>/);
  assert.match(avis.a[0], /<contact@siltrag\.com>/);
  assert.match(avis.texte, /Reply-To: test0@example\.test/);
  assert.ok(corps(confirmation).includes(`${URL_SITE}/badge.html?t=${jeton}`));
  assert.ok(corps(avis).includes("Ligne 1\n.\nLigne 3") && corps(avis).includes(numero));

  // Visiteur : badge authentique, sans état d'entrée ni droit de valider
  const visiteur = navigateur();
  let b = await badge(visiteur, jeton);
  assert.equal(b.verification, `${URL_SITE}/verification.html?t=${jeton}`);
  assert.equal(b.controle, null);
  assert.equal((await visiteur.aller("api/entree.php", { t: jeton })).status, 403);

  // Équipe : retour au badge après connexion, première entrée, second scan
  const equipe = navigateur("41.0.0.2");
  assert.equal((await equipe.connexion("mauvais-code")).status, 403);
  r = await equipe.connexion(EQUIPE, jeton);
  assert.equal(r.headers.get("location"), `verification.html?t=${jeton}`);
  assert.deepEqual((await badge(equipe, jeton)).controle, { entree: null });
  const deux = await Promise.all([1, 2].map(() => equipe.aller("api/entree.php", { t: jeton })));
  assert.deepEqual(deux.map((x) => x.status).sort(), [201, 409]);
  assert.ok((await deux.find((x) => x.status === 409).json()).entree);
  assert.ok((await badge(equipe, jeton)).controle.entree);
  assert.equal((await equipe.aller("api/entree.php", { t: "0".repeat(32) })).status, 404);

  // L'équipe ne voit ni la liste ni l'export, et ne peut pas annuler un badge
  for (const page of ["admin.php", "admin.php?export=1"]) {
    const t = await (await equipe.aller(page)).text();
    assert.ok(t.includes("Contrôle des entrées") && !t.includes("example.test"));
  }
  await equipe.aller("admin.php", { csrf: await equipe.csrf(), action: "annuler", id: "1" });
  assert.equal((await badge(visiteur, jeton)).statut, 200);

  // Organisation : liste, export, annulation
  const admin = navigateur("41.0.0.3");
  assert.equal((await admin.connexion(ADMIN)).status, 303);
  assert.ok((await (await admin.aller("admin.php")).text()).includes("test0@example.test"));
  assert.ok((await (await admin.aller("admin.php?export=1")).text()).includes("SIL27-00001"));
  await admin.aller("admin.php", { csrf: await admin.csrf(), action: "annuler", id: "1" });
  assert.equal((await badge(equipe, jeton)).statut, 410);
  assert.equal((await equipe.aller("api/entree.php", { t: jeton })).status, 410);

  // Trop d'essais : bloqué pour cette adresse seulement
  const intrus = navigateur("41.0.0.4");
  for (let i = 0; i < 8; i++) assert.equal((await intrus.connexion("essai" + i)).status, 403);
  assert.equal((await intrus.connexion(EQUIPE)).status, 429);
  assert.equal((await navigateur("41.0.0.5").connexion(EQUIPE)).status, 303);

  // Panne d'e-mail : l'inscription est gardée
  smtpEnPanne = true;
  r = await inscrire("41.0.0.6");
  assert.equal(r.status, 201);
  assert.equal((await r.json()).email_envoye, false);
  smtpEnPanne = false;

  assert.doesNotMatch(journal, /PHP (Warning|Notice|Deprecated|Fatal)/);
  console.log("OK : parcours complet validé");
} catch (e) {
  console.error(journal.split("\n").filter((l) => /PHP|SILTRAG/.test(l)).join("\n"));
  throw e;
} finally {
  await new Promise((ok) => { php.once("exit", ok); php.kill(); });
  smtp.close();
  rmSync(donnees, { recursive: true, force: true });
}
