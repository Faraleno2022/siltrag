<?php
/* Administration des inscriptions : liste, export pour Excel, annulation des badges.
   Le mot de passe est dans siltrag-data/mot-de-passe.txt, sur le serveur, jamais dans ce dépôt. */
declare(strict_types=1);
require __DIR__ . '/api/lib.php';

const PAR_PAGE = 50;
const INACTIVITE = 7200;       // déconnexion après 2 h sans action
const ESSAIS_MAX = 8;          // mots de passe erronés par connexion internet...
const ESSAIS_DUREE = 900;      // ...en 15 minutes
const MDP_MIN = 10;

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

function h(mixed $t): string
{
    return htmlspecialchars((string) $t, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function champ(array $source, string $cle): string
{
    $v = $source[$cle] ?? '';
    return is_string($v) && preg_match('//u', $v) ? trim($v) : '';
}

function haut(string $titre, string $classe = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= h($titre) ?> — SILTRAG2027</title>
  <link rel="icon" type="image/png" href="assets/img/favicon-64.png">
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700;800&amp;family=Source+Sans+3:wght@400;500;600&amp;display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/style.css?v=2026123004">
</head>
<body class="badge-page admin <?= h($classe) ?>">
  <header class="badge-page__header"><a href="index.html"><img src="assets/img/logo-siltrag-blanc.png" alt="SILTRAG — accueil" width="996" height="334"></a></header>
  <main>
<?php
}

function bas(): void
{
    echo "  </main>\n</body>\n</html>\n";
    exit;
}

function rediriger(string $requete = ''): void
{
    header('Location: admin.php' . ($requete !== '' ? "?$requete" : ''), true, 303);
    exit;
}

/* ---------- Base et session ---------- */
try {
    $pdo = base();
    $pdo->exec('CREATE TABLE IF NOT EXISTS essais_admin (connexion TEXT NOT NULL, le INTEGER NOT NULL)');
} catch (Throwable $e) {
    error_log('SILTRAG admin : ' . $e->getMessage());
    http_response_code(500);
    haut('Administration', 'admin--login');
    echo '<div class="admin__card"><h1>Base inaccessible</h1><p>Vérifiez que l’extension <code>pdo_sqlite</code> est activée et que le dossier <code>siltrag-data</code> peut être créé à côté du dossier public du site.</p></div>';
    bas();
}

$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
session_name('siltrag_admin');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'cookie_secure' => $https, 'use_strict_mode' => true]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));

$post = $_SERVER['REQUEST_METHOD'] === 'POST';
$action = $post ? champ($_POST, 'action') : '';
if ($post && !hash_equals($_SESSION['csrf'], champ($_POST, 'csrf'))) {
    rediriger(); // session expirée ou formulaire étranger
}
$csrf = '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';

/* ---------- Mot de passe ---------- */
$fichier = config()['dossier_donnees'] . '/mot-de-passe.txt';
$secret = is_file($fichier) ? trim((string) file_get_contents($fichier), " \t\r\n\0\x0B\u{FEFF}") : '';
$chiffre = (password_get_info($secret)['algo'] ?? null) !== null;
if ($secret !== '' && !$chiffre && strlen($secret) >= MDP_MIN) {
    // Mot de passe déposé en clair : il est aussitôt remplacé par son empreinte.
    $empreinte = password_hash($secret, PASSWORD_DEFAULT);
    if (@file_put_contents($fichier, $empreinte . "\n", LOCK_EX) === false) {
        error_log('SILTRAG admin : mot-de-passe.txt ne peut pas être protégé (droits d’écriture).');
    }
    @chmod($fichier, 0600);
    $secret = $empreinte;
    $chiffre = true;
}
if (!$chiffre) {
    unset($_SESSION['admin']);
    haut('Administration', 'admin--login'); ?>
    <div class="admin__card">
      <h1>Choisir le mot de passe</h1>
      <?php if ($secret !== ''): ?><p class="admin__ko">Le mot de passe déposé est trop court : il faut au moins <?= MDP_MIN ?> caractères.</p><?php endif ?>
      <ol>
        <li>Ouvrez le gestionnaire de fichiers de votre hébergement.</li>
        <li>Dans le dossier <code>siltrag-data</code>, à côté du dossier public du site, créez le fichier <code>mot-de-passe.txt</code>.</li>
        <li>Écrivez-y seulement votre mot de passe (<?= MDP_MIN ?> caractères au moins), puis enregistrez.</li>
        <li>Rechargez cette page : le mot de passe sera aussitôt chiffré dans le fichier.</li>
      </ol>
    </div>
<?php bas();
}

/* ---------- Connexion ---------- */
$cle = hash('sha256', $secret); // changer le mot de passe déconnecte tout le monde
$connecte = ($_SESSION['admin'] ?? '') === $cle && time() - ($_SESSION['vu'] ?? 0) < INACTIVITE;
if (!$connecte) {
    $erreur = '';
    if ($action === 'connexion') {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $pdo->prepare('DELETE FROM essais_admin WHERE le < ?')->execute([time() - ESSAIS_DUREE]);
        // L'essai est compté avant la vérification, pour que des envois simultanés ne passent pas la limite.
        $pdo->prepare('INSERT INTO essais_admin (connexion, le) VALUES (?, ?)')->execute([$ip, time()]);
        $r = $pdo->prepare('SELECT COUNT(*) FROM essais_admin WHERE connexion = ?');
        $r->execute([$ip]);
        $mdp = $_POST['mot_de_passe'] ?? '';
        if ((int) $r->fetchColumn() > ESSAIS_MAX) {
            http_response_code(429);
            $erreur = 'Trop d’essais. Réessayez dans 15 minutes.';
        } elseif (is_string($mdp) && password_verify(trim($mdp), $secret)) {
            $pdo->prepare('DELETE FROM essais_admin WHERE connexion = ?')->execute([$ip]);
            session_regenerate_id(true);
            $_SESSION = ['admin' => $cle, 'vu' => time(), 'csrf' => bin2hex(random_bytes(16))];
            rediriger();
        } else {
            http_response_code(403);
            $erreur = 'Mot de passe incorrect.';
        }
    }
    haut('Administration', 'admin--login'); ?>
    <div class="admin__card">
      <h1>Administration</h1>
      <form method="post" action="admin.php">
        <?= $csrf ?>
        <input type="hidden" name="action" value="connexion">
        <label>Mot de passe<input type="password" name="mot_de_passe" required autofocus autocomplete="current-password"></label>
        <?php if ($erreur !== ''): ?><p class="admin__ko" role="alert"><?= h($erreur) ?></p><?php endif ?>
        <button class="btn btn--accent">Se connecter</button>
      </form>
    </div>
<?php bas();
}
$_SESSION['vu'] = time();

if ($action === 'deconnexion') {
    $_SESSION = [];
    session_destroy();
    rediriger();
}

/* ---------- Filtres ---------- */
$source = $post ? $_POST : $_GET;
$q = champ($source, 'q');
$type = in_array(champ($source, 'type'), TYPES, true) ? champ($source, 'type') : '';
$etat = in_array(champ($source, 'etat'), ['valides', 'annules'], true) ? champ($source, 'etat') : '';
$page = max(1, (int) champ($source, 'page'));
$requete = fn (int $p) => http_build_query(array_filter(['q' => $q, 'type' => $type, 'etat' => $etat, 'page' => $p > 1 ? $p : '']));

/* ---------- Annuler ou rétablir un badge ---------- */
if ($action === 'annuler' || $action === 'retablir') {
    $r = $pdo->prepare('UPDATE inscriptions SET annule_le = ? WHERE id = ?');
    $r->execute([$action === 'annuler' ? time() : null, (int) champ($_POST, 'id')]);
    rediriger($requete($page));
}

$ou = ['1 = 1'];
$valeurs = [];
if ($q !== '') {
    $motif = '%' . addcslashes($q, '%_\\') . '%';
    $cond = [];
    foreach (['nom', 'email', 'telephone', 'organisation', 'fonction', 'pays'] as $c) {
        $cond[] = "$c LIKE ? ESCAPE '\\'";
        $valeurs[] = $motif;
    }
    if (preg_match('/^(?:SIL27-)?0*(\d{1,9})$/i', $q, $m)) {
        $cond[] = 'id = CAST(? AS INTEGER)';
        $valeurs[] = $m[1];
    }
    $ou[] = '(' . implode(' OR ', $cond) . ')';
}
if ($type !== '') {
    $ou[] = 'type = ?';
    $valeurs[] = $type;
}
if ($etat !== '') {
    $ou[] = 'annule_le IS ' . ($etat === 'annules' ? 'NOT NULL' : 'NULL');
}
$ou = implode(' AND ', $ou);

/* ---------- Export pour Excel (CSV, séparateur « ; ») ---------- */
if (!$post && champ($_GET, 'export') === '1') {
    // Un texte commençant par = + - @ serait exécuté comme une formule par Excel.
    $sur = fn (string $t) => preg_match('/^\s*[=+\-@]/u', $t) ? "'" . $t : $t;
    // Le téléphone est écrit comme texte, pour garder le « + » et les zéros.
    $tel = fn (string $t) => '="' . preg_replace('/[^0-9+ ().\/-]/', '', $t) . '"';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="inscriptions-siltrag-' . gmdate('Y-m-d') . '.csv"');
    $s = fopen('php://output', 'w');
    fwrite($s, "\u{FEFF}");
    fputcsv($s, ['Numéro', 'Date (GMT)', 'Nom et prénom(s)', 'Téléphone / WhatsApp', 'E-mail', 'Pays', 'Fonction',
        'Entreprise / Institution', 'Secteur', 'Type', 'B2B', 'Observations', 'Badge'], ';', '"', '');
    $r = $pdo->prepare("SELECT id, cree_le, nom, telephone, email, pays, fonction, organisation, secteur, type, b2b, message, annule_le
        FROM inscriptions WHERE $ou ORDER BY id");
    $r->execute($valeurs);
    while ($i = $r->fetch()) {
        fputcsv($s, [numero((int) $i['id']), gmdate('d/m/Y H:i', (int) $i['cree_le']), $sur($i['nom']), $tel($i['telephone']),
            $sur($i['email']), $sur($i['pays']), $sur($i['fonction']), $sur($i['organisation']), $sur($i['secteur']),
            $i['type'], $i['b2b'], $sur($i['message']), $i['annule_le'] === null ? 'Valide' : 'Annulé'], ';', '"', '');
    }
    exit;
}

/* ---------- Liste ---------- */
$stats = $pdo->query('SELECT type, COUNT(*) FROM inscriptions WHERE annule_le IS NULL GROUP BY type')->fetchAll(PDO::FETCH_KEY_PAIR);
$annules = (int) $pdo->query('SELECT COUNT(*) FROM inscriptions WHERE annule_le IS NOT NULL')->fetchColumn();
$b2b = (int) $pdo->query("SELECT COUNT(*) FROM inscriptions WHERE annule_le IS NULL AND b2b = 'Oui'")->fetchColumn();
$r = $pdo->prepare("SELECT COUNT(*) FROM inscriptions WHERE $ou");
$r->execute($valeurs);
$total = (int) $r->fetchColumn();
$pages = max(1, (int) ceil($total / PAR_PAGE));
$page = min($page, $pages);
$r = $pdo->prepare("SELECT id, jeton, cree_le, nom, telephone, email, pays, fonction, organisation, secteur, type, b2b, message, annule_le
    FROM inscriptions WHERE $ou ORDER BY id DESC LIMIT " . PAR_PAGE . ' OFFSET ' . ($page - 1) * PAR_PAGE);
$r->execute($valeurs);
$lignes = $r->fetchAll();
$export = $requete(1);

haut('Inscriptions'); ?>
    <div class="admin__top">
      <h1>Inscriptions</h1>
      <form method="post" action="admin.php"><?= $csrf ?><button class="admin__link" name="action" value="deconnexion">Se déconnecter</button></form>
    </div>
    <ul class="admin__stats">
      <li><strong><?= array_sum($stats) ?></strong>badges valides</li>
<?php foreach (TYPES as $t): if (!empty($stats[$t])): ?>
      <li><strong><?= (int) $stats[$t] ?></strong><?= h($t) ?></li>
<?php endif; endforeach ?>
      <li><strong><?= $b2b ?></strong>pour les rencontres B2B</li>
      <li><strong><?= $annules ?></strong>annulés</li>
    </ul>
    <form class="admin__filters" method="get" action="admin.php">
      <label>Rechercher<input type="search" name="q" value="<?= h($q) ?>" placeholder="Nom, e-mail, numéro…"></label>
      <label>Type<select name="type"><option value="">Tous</option>
<?php foreach (TYPES as $t): ?>        <option<?= $t === $type ? ' selected' : '' ?>><?= h($t) ?></option>
<?php endforeach ?>      </select></label>
      <label>Badge<select name="etat"><option value="">Tous</option><option value="valides"<?= $etat === 'valides' ? ' selected' : '' ?>>Valides</option><option value="annules"<?= $etat === 'annules' ? ' selected' : '' ?>>Annulés</option></select></label>
      <button class="btn btn--primary">Filtrer</button>
      <a class="btn btn--accent" href="admin.php?export=1<?= $export !== '' ? '&amp;' . h($export) : '' ?>">Exporter vers Excel</a>
    </form>
    <p><?= $total ?> inscription<?= $total > 1 ? 's' : '' ?><?= $q . $type . $etat !== '' ? ' pour ce filtre · <a href="admin.php">tout afficher</a>' : '' ?></p>
<?php if ($lignes): ?>
    <div class="admin__table"><table>
      <thead><tr><th>Numéro</th><th>Participant</th><th>Contact</th><th>Organisation</th><th>Participation</th><th>Badge</th></tr></thead>
      <tbody>
<?php foreach ($lignes as $i): $annule = $i['annule_le'] !== null; ?>
        <tr<?= $annule ? ' class="is-cancelled"' : '' ?>>
          <td class="nowrap"><?= numero((int) $i['id']) ?><small><?= gmdate('d/m/Y H:i', (int) $i['cree_le']) ?></small></td>
          <td><strong><?= h($i['nom']) ?></strong><small><?= h($i['fonction']) ?></small><small><?= h($i['pays']) ?></small></td>
          <td><a href="mailto:<?= h(rawurlencode($i['email'])) ?>"><?= h($i['email']) ?></a><small><?= h($i['telephone']) ?></small></td>
          <td><?= h($i['organisation']) ?><small><?= h($i['secteur']) ?></small></td>
          <td><?= h($i['type']) ?><small>B2B : <?= h($i['b2b']) ?></small><?php if ($i['message'] !== ''): ?><small><?= nl2br(h($i['message'])) ?></small><?php endif ?></td>
          <td class="nowrap">
<?php if ($annule): ?>
            <span class="admin__ko">Annulé</span>
<?php else: ?>
            <span class="admin__ok">Valide</span> · <a href="badge.html?t=<?= h($i['jeton']) ?>" target="_blank" rel="noopener">Voir</a>
<?php endif ?>
            <form method="post" action="admin.php"><?= $csrf ?>
              <input type="hidden" name="id" value="<?= (int) $i['id'] ?>"><input type="hidden" name="q" value="<?= h($q) ?>"><input type="hidden" name="type" value="<?= h($type) ?>"><input type="hidden" name="etat" value="<?= h($etat) ?>"><input type="hidden" name="page" value="<?= $page ?>">
              <button class="admin__link<?= $annule ? '' : ' admin__link--danger' ?>" name="action" value="<?= $annule ? 'retablir' : 'annuler' ?>" aria-label="<?= ($annule ? 'Rétablir' : 'Annuler') . ' le badge de ' . h($i['nom']) ?>"><?= $annule ? 'Rétablir' : 'Annuler le badge' ?></button>
            </form>
          </td>
        </tr>
<?php endforeach ?>
      </tbody>
    </table></div>
<?php if ($pages > 1): ?>
    <nav class="admin__pages" aria-label="Pages">
      <?php if ($page > 1): ?><a href="admin.php?<?= h($requete($page - 1)) ?>">← Précédente</a><?php endif ?>
      <span>Page <?= $page ?> sur <?= $pages ?></span>
      <?php if ($page < $pages): ?><a href="admin.php?<?= h($requete($page + 1)) ?>">Suivante →</a><?php endif ?>
    </nav>
<?php endif; endif;
bas();
