<?php
/* Fonctions communes de l'API d'inscription. */
declare(strict_types=1);

const TYPES = ['Visiteur', 'Professionnel', 'Entreprise', 'Institution', 'Exposant', 'Partenaire', 'Média'];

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
    return $pdo;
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
    $entetes = [
        'From' => 'SILTRAG 2027 <' . $de . '>',
        'Reply-To' => $repondre_a,
        'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=UTF-8',
        'Content-Transfer-Encoding' => 'base64',
    ];
    $sujet = implode("\r\n ", array_map(
        fn ($m) => '=?UTF-8?B?' . base64_encode($m) . '?=',
        decouper($sujet, 40)
    ));
    $corps = rtrim(chunk_split(base64_encode($texte)));
    // Certains hébergeurs refusent l'option -f : nouvel essai sans elle.
    return @mail($a, $sujet, $corps, $entetes, '-f' . $de) || @mail($a, $sujet, $corps, $entetes);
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
