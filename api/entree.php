<?php
/* POST t=jeton : enregistre l'entrée du jour d'un badge. Réservé à l'équipe d'accueil connectée. */
declare(strict_types=1);
require __DIR__ . '/lib.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    repondre(405, ['erreur' => 'Méthode non autorisée.']);
}
if (role_connecte() === '') {
    repondre(403, ['erreur' => 'Connexion de l’équipe requise.']);
}
$jeton = $_POST['t'] ?? '';
try {
    $pdo = base();
    $r = $pdo->prepare('SELECT id, annule_le FROM inscriptions WHERE jeton = ?');
    $r->execute([is_string($jeton) ? $jeton : '']);
    $b = $r->fetch();
    if (!$b) {
        repondre(404, ['erreur' => 'Badge inconnu.']);
    }
    if ($b['annule_le'] !== null) {
        repondre(410, ['erreur' => 'Badge annulé.']);
    }
    // La clé primaire (badge, jour) départage deux scans simultanés : un seul insère la ligne.
    $r = $pdo->prepare('INSERT OR IGNORE INTO entrees (inscription_id, jour, le) VALUES (?, ?, ?)');
    $r->execute([$b['id'], gmdate('Y-m-d'), time()]);
    $nouvelle = $r->rowCount() === 1;
    $entree = entree_du_jour($pdo, (int) $b['id']);
} catch (Throwable $e) {
    error_log('SILTRAG entrée : ' . $e->getMessage());
    repondre(500, ['erreur' => 'Le service est momentanément indisponible.']);
}
repondre($nouvelle ? 201 : 409, ['entree' => $entree]);
