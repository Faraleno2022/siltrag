<?php
/* GET  : indique si l'inscription en ligne est disponible sur cet hébergement.
   POST : enregistre une inscription, envoie les e-mails et renvoie le lien du badge. */
declare(strict_types=1);
require __DIR__ . '/lib.php';

try {
    $pdo = base();
} catch (Throwable $e) {
    error_log('SILTRAG inscription : ' . $e->getMessage());
    repondre($_SERVER['REQUEST_METHOD'] === 'GET' ? 200 : 500, [
        'disponible' => false,
        'erreur' => 'Le service d’inscription est momentanément indisponible.',
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    repondre(200, ['disponible' => true]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondre(405, ['erreur' => 'Méthode non autorisée.']);
}

/* ---------- Champs ---------- */
$limites = ['nom' => 80, 'telephone' => 30, 'email' => 120, 'pays' => 60, 'fonction' => 80,
    'organisation' => 100, 'secteur' => 100, 'type' => 20, 'b2b' => 3, 'message' => 2000];
$v = [];
$invalides = [];
foreach ($limites as $champ => $max) {
    $brut = $_POST[$champ] ?? '';
    $brut = is_string($brut) && preg_match('//u', $brut) ? $brut : '';
    // Le message garde ses retours à la ligne ; les autres champs tiennent sur une ligne.
    $motif = $champ === 'message' ? '/[^\P{C}\n]+/u' : '/[\p{C}\s]+/u';
    $v[$champ] = trim((string) preg_replace($motif, $champ === 'message' ? '' : ' ', $brut));
    if (longueur($v[$champ]) > $max || ($v[$champ] === '' && $champ !== 'message')) {
        $invalides[] = $champ;
    }
}
if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
    $invalides[] = 'email';
}
if (strlen((string) preg_replace('/\D/', '', $v['telephone'])) < 8) {
    $invalides[] = 'telephone';
}
// Le nom est repris dans l'e-mail de confirmation : pas de lien publicitaire dedans.
if (preg_match('~://|www\.|@~i', $v['nom'])) {
    $invalides[] = 'nom';
}
if (!in_array($v['type'], TYPES, true)) {
    $invalides[] = 'type';
}
if (!in_array($v['b2b'], ['Oui', 'Non'], true)) {
    $invalides[] = 'b2b';
}
if (empty($_POST['confirmation'])) {
    $invalides[] = 'confirmation';
}

/* ---------- Photo (déjà recadrée et réduite en JPEG par le navigateur) ---------- */
$photo = '';
$f = $_FILES['photo'] ?? null;
if (is_array($f) && $f['error'] === UPLOAD_ERR_OK && $f['size'] <= 1500000 && is_uploaded_file($f['tmp_name'])) {
    $infos = @getimagesize($f['tmp_name']);
    if ($infos && $infos[2] === IMAGETYPE_JPEG && $infos[0] >= 200 && $infos[1] >= 250 && $infos[0] <= 1600 && $infos[1] <= 2000) {
        $photo = (string) file_get_contents($f['tmp_name']);
        if (function_exists('imagecreatefromjpeg')) {
            // Réencodage : retire les métadonnées et tout contenu caché.
            $image = @imagecreatefromjpeg($f['tmp_name']);
            $photo = '';
            if ($image) {
                ob_start();
                imagejpeg($image, null, 88);
                $photo = (string) ob_get_clean();
            }
        }
    }
}
if ($photo === '') {
    $invalides[] = 'photo';
}
if ($invalides) {
    repondre(422, ['erreur' => 'Merci de compléter ou de corriger les champs signalés en rouge.',
        'champs' => array_values(array_unique($invalides))]);
}

/* ---------- Enregistrement ---------- */
$url = url_site();
$jeton = bin2hex(random_bytes(16));
$connexion = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
try {
    $pdo->exec('BEGIN IMMEDIATE');
    $compter = function (string $colonne, string $valeur) use ($pdo): int {
        $r = $pdo->prepare("SELECT COUNT(*) FROM inscriptions WHERE cree_le > ? AND $colonne = ?");
        $r->execute([time() - 86400, $valeur]);
        return (int) $r->fetchColumn();
    };
    if ($compter('connexion', $connexion) >= config()['max_par_connexion']
        || $compter('email', strtolower($v['email'])) >= config()['max_par_email']) {
        $pdo->exec('ROLLBACK');
        repondre(429, ['erreur' => 'Trop d’inscriptions envoyées aujourd’hui avec cette adresse ou cette connexion. Réessayez demain ou écrivez-nous.']);
    }
    $r = $pdo->prepare('INSERT INTO inscriptions
        (jeton, cree_le, connexion, nom, telephone, email, pays, fonction, organisation, secteur, type, b2b, message, photo)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    foreach ([$jeton, time(), $connexion, $v['nom'], $v['telephone'], strtolower($v['email']), $v['pays'], $v['fonction'],
        $v['organisation'], $v['secteur'], $v['type'], $v['b2b'], $v['message']] as $i => $valeur) {
        $r->bindValue($i + 1, $valeur);
    }
    $r->bindValue(14, $photo, PDO::PARAM_LOB);
    $r->execute();
    $id = (int) $pdo->lastInsertId();
    $pdo->exec('COMMIT');
} catch (Throwable $e) {
    error_log('SILTRAG inscription : ' . $e->getMessage());
    repondre(500, ['erreur' => 'Votre inscription n’a pas pu être enregistrée. Réessayez dans quelques minutes.']);
}

/* ---------- E-mails ---------- */
$numero = numero($id);
$badge = "$url/badge.html?t=$jeton";
$contact = config()['email'];

$confirme = envoyer_mail($v['email'], "Confirmation de votre inscription au SILTRAG 2027 — $numero", <<<TXT
Bonjour {$v['nom']},

Votre demande d’inscription au SILTRAG 2027 a bien été envoyée.

Numéro d’inscription : $numero
Type de participant : {$v['type']}

Votre badge, avec son code QR de vérification, est à télécharger ici :
$badge

Ce lien est personnel : ne le partagez pas. Présentez votre badge, imprimé ou sur votre téléphone, à l’entrée du salon.

Si vous n’êtes pas à l’origine de cette demande, répondez à cet e-mail pour nous le signaler.

Merci pour votre inscription !
Commissariat général du SILTRAG 2027
TXT, $contact);

$message = $v['message'] === '' ? '-' : $v['message'];
$avise = envoyer_mail($contact, "Inscription SILTRAG 2027 — {$v['type']} — {$v['nom']}", <<<TXT
Nouvelle inscription $numero

1. INFORMATIONS PERSONNELLES
Nom et prénom(s) : {$v['nom']}
Téléphone / WhatsApp : {$v['telephone']}
Adresse e-mail : {$v['email']}
Pays : {$v['pays']}
Fonction : {$v['fonction']}

2. INFORMATIONS PROFESSIONNELLES
Entreprise / Institution : {$v['organisation']}
Secteur d’activité : {$v['secteur']}

3. PARTICIPATION
Type de participant : {$v['type']}
Rencontres B2B : {$v['b2b']}
Attentes ou observations : $message

Badge et photo : $badge
TXT, $v['email']);

if (!$confirme || !$avise) {
    error_log("SILTRAG inscription $numero : e-mail non envoyé (participant=" . (int) $confirme . ', organisation=' . (int) $avise . ')');
}

repondre(201, ['jeton' => $jeton, 'numero' => $numero, 'email_envoye' => $confirme]);
