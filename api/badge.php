<?php
/* GET ?t=jeton : données publiques d'un badge (ni e-mail ni téléphone). Sert au badge et à sa vérification. */
declare(strict_types=1);
require __DIR__ . '/lib.php';

$jeton = $_GET['t'] ?? '';
if (!is_string($jeton) || !preg_match('/^[0-9a-f]{32}$/', $jeton)) {
    repondre(404, ['erreur' => 'Badge inconnu.']);
}
try {
    $pdo = base();
    $r = $pdo->prepare('SELECT id, cree_le, nom, pays, fonction, organisation, type, photo, annule_le FROM inscriptions WHERE jeton = ?');
    $r->execute([$jeton]);
    $b = $r->fetch();
    // L'état d'entrée n'est donné qu'à l'équipe connectée.
    $controle = $b && role_connecte() !== '' ? ['entree' => entree_du_jour($pdo, (int) $b['id'])] : null;
} catch (Throwable $e) {
    error_log('SILTRAG badge : ' . $e->getMessage());
    repondre(500, ['erreur' => 'Le service est momentanément indisponible.']);
}
if (!$b) {
    repondre(404, ['erreur' => 'Badge inconnu.']);
}
if ($b['annule_le'] !== null) {
    repondre(410, ['erreur' => 'Badge annulé.', 'numero' => numero((int) $b['id']), 'nom' => $b['nom']]);
}
repondre(200, [
    'numero' => numero((int) $b['id']),
    'date' => gmdate('c', (int) $b['cree_le']),
    'nom' => $b['nom'],
    'pays' => $b['pays'],
    'fonction' => $b['fonction'],
    'organisation' => $b['organisation'],
    'type' => $b['type'],
    'photo' => 'data:image/jpeg;base64,' . base64_encode($b['photo']),
    'controle' => $controle,
    'verification' => url_site() . "/verification.html?t=$jeton",
]);
