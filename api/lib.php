<?php
/* Fonctions communes de l'API d'inscription. */
declare(strict_types=1);

const TYPES = ['Visiteur', 'Professionnel', 'Entreprise', 'Institution', 'Exposant', 'Partenaire', 'Média'];
const SESSION = 'siltrag_admin';
const MDP_MIN = 10;
const ROLES = [ // inactivité avant déconnexion : 2 h, ou une journée de salon pour l'équipe
    'admin' => ['variable' => 'SILTRAG_MDP_ADMIN', 'inactivite' => 7200],
    'equipe' => ['variable' => 'SILTRAG_CODE_EQUIPE', 'inactivite' => 50400],
];

ini_set('display_errors', '0');

function config(): array
{
    static $c = null;
    return $c ??= require __DIR__ . '/config.php';
}

function repondre(int $code, array $donnees): void
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function base(): PDO
{
    $dossier = config()['dossier_donnees'];
    if (!is_dir($dossier) && !@mkdir($dossier, 0700, true) && !is_dir($dossier)) {
        throw new RuntimeException("Dossier de données impossible à créer : $dossier");
    }
    // Protection supplémentaire si le dossier se retrouve malgré tout dans une zone publique (Apache).
    if (!is_file("$dossier/.htaccess")) {
        file_put_contents("$dossier/.htaccess", "Require all denied\n");
    }
    $pdo = new PDO("sqlite:$dossier/inscriptions.sqlite", null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->exec('CREATE TABLE IF NOT EXISTS inscriptions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        jeton TEXT NOT NULL UNIQUE,
        cree_le INTEGER NOT NULL,
        connexion TEXT NOT NULL,
        nom TEXT NOT NULL, telephone TEXT NOT NULL, email TEXT NOT NULL, pays TEXT NOT NULL,
        fonction TEXT NOT NULL, organisation TEXT NOT NULL, secteur TEXT NOT NULL,
        type TEXT NOT NULL, b2b TEXT NOT NULL, message TEXT NOT NULL,
        photo BLOB NOT NULL,
        annule_le INTEGER
    )');
    // Base créée avant l'ajout de l'annulation des badges.
    $colonnes = $pdo->query('PRAGMA table_info(inscriptions)')->fetchAll(PDO::FETCH_COLUMN, 1);
    if (!in_array('annule_le', $colonnes, true)) {
        $pdo->exec('ALTER TABLE inscriptions ADD COLUMN annule_le INTEGER');
    }
    $pdo->exec('CREATE TABLE IF NOT EXISTS entrees (
        inscription_id INTEGER NOT NULL,
        jour TEXT NOT NULL,
        le INTEGER NOT NULL,
        PRIMARY KEY (inscription_id, jour)
    )');
    return $pdo;
}

/** Heure de l'entrée d'aujourd'hui, ou null. Conakry est à l'heure GMT. */
function entree_du_jour(PDO $pdo, int $id): ?string
{
    $r = $pdo->prepare('SELECT le FROM entrees WHERE inscription_id = ? AND jour = ?');
    $r->execute([$id, gmdate('Y-m-d')]);
    $le = $r->fetchColumn();
    return $le === false ? null : gmdate('c', (int) $le);
}

/** Adresse du visiteur. Derrière Render, REMOTE_ADDR est celle du proxy, commune à tous. */
function adresse_ip(): string
{
    if (getenv('RENDER')) {
        $ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? trim(explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

/* ---------- Connexion de l'organisation (admin) et de l'équipe d'accueil (equipe) ---------- */
/** Mot de passe d'un rôle, ou '' s'il est absent ou trop court. */
function mot_de_passe(string $role): string
{
    $mdp = trim((string) getenv(ROLES[$role]['variable']));
    return strlen($mdp) >= MDP_MIN ? $mdp : '';
}

function ouvrir_session(): void
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $duree = max(array_column(ROLES, 'inactivite'));
    session_name(SESSION);
    session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'cookie_secure' => $https,
        'use_strict_mode' => true, 'gc_maxlifetime' => $duree, 'cookie_lifetime' => $duree]);
}

/** 'admin', 'equipe' ou '' (visiteur). Changer un mot de passe déconnecte ceux qui l'utilisaient. */
function role_connecte(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (empty($_COOKIE[SESSION])) {
            return '';
        }
        ouvrir_session();
    }
    $role = $_SESSION['role'] ?? '';
    if (!isset(ROLES[$role]) || mot_de_passe($role) === ''
        || !hash_equals(hash('sha256', mot_de_passe($role)), $_SESSION['cle'])
        || time() - $_SESSION['vu'] >= ROLES[$role]['inactivite']) {
        return '';
    }
    $_SESSION['vu'] = time();
    return $role;
}

function numero(int $id): string
{
    return sprintf('SIL27-%05d', $id);
}

function url_site(): string
{
    $url = rtrim((string) config()['site_url'], '/');
    if ($url !== '') {
        return $url;
    }
    $hote = $_SERVER['HTTP_HOST'] ?? '';
    if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $hote)) {
        repondre(400, ['erreur' => 'Adresse du site invalide.']);
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $chemin = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'], 2)), '/.');
    return ($https ? 'https://' : 'http://') . $hote . $chemin;
}

/** Longueur en caractères, sans dépendre de l'extension mbstring. */
function longueur(string $texte): int
{
    return (int) preg_match_all('/./us', $texte);
}

function envoyer_mail(string $a, string $sujet, string $texte, string $repondre_a): bool
{
    $de = config()['email'];
    $mdp = (string) getenv('SMTP_MDP');
    if ($mdp === '') {
        error_log('SILTRAG e-mail : variable SMTP_MDP absente.');
        return false;
    }
    $sujet = implode("\r\n ", array_map(
        fn ($m) => '=?UTF-8?B?' . base64_encode($m) . '?=',
        decouper($sujet, 40)
    ));
    $message = implode("\r\n", [
        'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
        'Message-ID: <' . bin2hex(random_bytes(16)) . strrchr($de, '@') . '>',
        "From: SILTRAG 2027 <$de>",
        "To: $a",
        "Reply-To: $repondre_a",
        "Subject: $sujet",
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
        '',
        chunk_split(base64_encode($texte)),
    ]);
    $flux = fopen('php://temp', 'r+');
    fwrite($flux, $message);
    rewind($flux);
    $c = curl_init(config()['smtp']);
    curl_setopt_array($c, [
        CURLOPT_USERNAME => $de,
        CURLOPT_PASSWORD => $mdp,
        CURLOPT_MAIL_FROM => "<$de>",
        CURLOPT_MAIL_RCPT => ["<$a>"],
        CURLOPT_UPLOAD => true,
        CURLOPT_READFUNCTION => fn ($c, $f, int $n) => (string) fread($flux, $n),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
    ]);
    $ok = curl_exec($c) !== false;
    if (!$ok) {
        error_log('SILTRAG e-mail : ' . curl_error($c));
    }
    return $ok;
}

/** Découpe un texte UTF-8 en morceaux de $n octets au plus, sans couper un caractère. */
function decouper(string $texte, int $n): array
{
    $morceaux = [''];
    foreach (preg_split('//u', $texte, -1, PREG_SPLIT_NO_EMPTY) as $c) {
        if (strlen(end($morceaux) . $c) > $n) {
            $morceaux[] = '';
        }
        $morceaux[count($morceaux) - 1] .= $c;
    }
    return $morceaux;
}
